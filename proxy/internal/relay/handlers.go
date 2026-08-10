// Package relay implements the endpoints CurseForgeClient.php's methods map
// onto, mirroring real CurseForge's REST shape 1:1 so nothing above
// CurseForgeClient (CurseForgeSource, ModpackManifest parsing, ...) has to
// know a proxy exists at all. The one deliberate deviation is downloadUrl:
// every file object's downloadUrl is rewritten to point back at this
// proxy's own /download endpoint instead of the real CDN, because
// CurseForge's CDN now requires the real API key on file downloads too - the
// only way to keep that key server-side is for this proxy to be the thing
// that presents it, streaming the actual bytes back itself.
package relay

import (
	"bytes"
	"encoding/json"
	"fmt"
	"io"
	"log"
	"net/http"

	"github.com/ptyro/mcmodpack-proxy/internal/curseforge"
)

type Handler struct {
	CF *curseforge.Client

	// PublicBase is this proxy's own externally-reachable base URL (e.g.
	// https://cf-proxy.example.com), used to build the rewritten
	// downloadUrl values. Must not have a trailing slash.
	PublicBase string
}

func (h *Handler) Search(w http.ResponseWriter, r *http.Request) {
	h.relayGET(w, r, "/mods/search", r.URL.Query())
}

func (h *Handler) GetMod(w http.ResponseWriter, r *http.Request) {
	h.relayGET(w, r, "/mods/"+r.PathValue("modId"), nil)
}

func (h *Handler) GetModFiles(w http.ResponseWriter, r *http.Request) {
	h.relayGET(w, r, "/mods/"+r.PathValue("modId")+"/files", r.URL.Query())
}

func (h *Handler) Changelog(w http.ResponseWriter, r *http.Request) {
	h.relayGET(w, r, "/mods/"+r.PathValue("modId")+"/files/"+r.PathValue("fileId")+"/changelog", nil)
}

// GetFile mirrors GET /v1/mods/{modId}/files/{fileId} - the one place a
// single file's downloadUrl needs rewriting before it reaches the client.
func (h *Handler) GetFile(w http.ResponseWriter, r *http.Request) {
	modID := r.PathValue("modId")
	fileID := r.PathValue("fileId")

	resp, err := h.CF.Do(r.Context(), http.MethodGet, "/mods/"+modID+"/files/"+fileID, nil, nil)
	if err != nil {
		log.Printf("getFile upstream error for mod=%s file=%s: %v", modID, fileID, err)
		writeError(w, http.StatusBadGateway, "upstream request failed")

		return
	}
	defer resp.Body.Close()

	body, err := io.ReadAll(resp.Body)
	if err != nil {
		writeError(w, http.StatusBadGateway, "failed reading upstream response")

		return
	}

	if resp.StatusCode != http.StatusOK {
		relayRawBody(w, resp.StatusCode, body)

		return
	}

	var payload struct {
		Data map[string]any `json:"data"`
	}

	if err := json.Unmarshal(body, &payload); err != nil {
		// Not the JSON shape we expected - relay verbatim rather than fail
		// closed, real CurseForge is the source of truth on shape.
		relayRawBody(w, resp.StatusCode, body)

		return
	}

	if payload.Data != nil {
		if _, ok := payload.Data["downloadUrl"]; ok {
			payload.Data["downloadUrl"] = h.downloadURL(modID, fileID)
		}
	}

	writeJSON(w, http.StatusOK, payload)
}

// GetFiles mirrors POST /v1/mods/files - bulk-resolves many files at once
// (used by CurseForgeSource::parseManifest() to resolve every mod in a
// manifest in one round trip). Every entry's own downloadUrl gets rewritten
// using that entry's own modId/id, since there's no single path-derived
// mod/file pair to lean on here like there is in GetFile.
func (h *Handler) GetFiles(w http.ResponseWriter, r *http.Request) {
	defer r.Body.Close()

	reqBody, err := io.ReadAll(r.Body)
	if err != nil {
		writeError(w, http.StatusBadRequest, "failed reading request body")

		return
	}

	resp, err := h.CF.Do(r.Context(), http.MethodPost, "/mods/files", nil, bytes.NewReader(reqBody))
	if err != nil {
		log.Printf("getFiles upstream error: %v", err)
		writeError(w, http.StatusBadGateway, "upstream request failed")

		return
	}
	defer resp.Body.Close()

	body, err := io.ReadAll(resp.Body)
	if err != nil {
		writeError(w, http.StatusBadGateway, "failed reading upstream response")

		return
	}

	if resp.StatusCode != http.StatusOK {
		relayRawBody(w, resp.StatusCode, body)

		return
	}

	// UseNumber() keeps modId/id as exact json.Number values rather than
	// float64 - a plain float64->string conversion risks scientific
	// notation for large IDs, which would build a broken rewritten URL.
	dec := json.NewDecoder(bytes.NewReader(body))
	dec.UseNumber()

	var payload struct {
		Data []map[string]any `json:"data"`
	}

	if err := dec.Decode(&payload); err != nil {
		relayRawBody(w, resp.StatusCode, body)

		return
	}

	for _, entry := range payload.Data {
		if _, ok := entry["downloadUrl"]; !ok {
			continue
		}

		modID := numberOrString(entry["modId"])
		fileID := numberOrString(entry["id"])
		if modID == "" || fileID == "" {
			continue
		}

		entry["downloadUrl"] = h.downloadURL(modID, fileID)
	}

	writeJSON(w, http.StatusOK, payload)
}

// Download has no real-CurseForge path equivalent - it's what every
// rewritten downloadUrl now points at. It re-resolves the file's real
// metadata (to get the real, current CDN URL), then streams the actual
// bytes back with io.Copy so a multi-hundred-MB modpack zip is never fully
// buffered in memory here.
func (h *Handler) Download(w http.ResponseWriter, r *http.Request) {
	modID := r.PathValue("modId")
	fileID := r.PathValue("fileId")

	resp, err := h.CF.Do(r.Context(), http.MethodGet, "/mods/"+modID+"/files/"+fileID, nil, nil)
	if err != nil {
		log.Printf("download metadata lookup failed for mod=%s file=%s: %v", modID, fileID, err)
		writeError(w, http.StatusBadGateway, "could not resolve file metadata")

		return
	}
	defer resp.Body.Close()

	body, err := io.ReadAll(resp.Body)
	if err != nil {
		writeError(w, http.StatusBadGateway, "failed reading upstream response")

		return
	}

	if resp.StatusCode != http.StatusOK {
		relayRawBody(w, resp.StatusCode, body)

		return
	}

	var payload struct {
		Data struct {
			DownloadURL string `json:"downloadUrl"`
		} `json:"data"`
	}

	if err := json.Unmarshal(body, &payload); err != nil || payload.Data.DownloadURL == "" {
		writeError(w, http.StatusNotFound, "file has no download URL")

		return
	}

	cdnResp, err := h.CF.DownloadFile(r.Context(), payload.Data.DownloadURL)
	if err != nil {
		log.Printf("download failed for mod=%s file=%s: %v", modID, fileID, err)
		writeError(w, http.StatusBadGateway, "download failed")

		return
	}
	defer cdnResp.Body.Close()

	if cdnResp.StatusCode != http.StatusOK {
		w.WriteHeader(cdnResp.StatusCode)
		io.Copy(w, cdnResp.Body)

		return
	}

	if cl := cdnResp.Header.Get("Content-Length"); cl != "" {
		w.Header().Set("Content-Length", cl)
	}

	contentType := cdnResp.Header.Get("Content-Type")
	if contentType == "" {
		contentType = "application/octet-stream"
	}
	w.Header().Set("Content-Type", contentType)

	w.WriteHeader(http.StatusOK)
	if _, err := io.Copy(w, cdnResp.Body); err != nil {
		log.Printf("download stream interrupted for mod=%s file=%s: %v", modID, fileID, err)
	}
}

func (h *Handler) downloadURL(modID, fileID string) string {
	return fmt.Sprintf("%s/v1/mods/%s/files/%s/download", h.PublicBase, modID, fileID)
}

// relayGET is used by every endpoint that has nothing to rewrite - a
// straight passthrough of real CurseForge's response, status code and body
// untouched.
func (h *Handler) relayGET(w http.ResponseWriter, r *http.Request, cfPath string, query map[string][]string) {
	resp, err := h.CF.Do(r.Context(), http.MethodGet, cfPath, query, nil)
	if err != nil {
		log.Printf("relay upstream error for %s: %v", cfPath, err)
		writeError(w, http.StatusBadGateway, "upstream request failed")

		return
	}
	defer resp.Body.Close()

	w.Header().Set("Content-Type", "application/json")
	w.WriteHeader(resp.StatusCode)
	io.Copy(w, resp.Body)
}

func relayRawBody(w http.ResponseWriter, status int, body []byte) {
	w.Header().Set("Content-Type", "application/json")
	w.WriteHeader(status)
	w.Write(body)
}

func writeJSON(w http.ResponseWriter, status int, v any) {
	out, err := json.Marshal(v)
	if err != nil {
		writeError(w, http.StatusInternalServerError, "failed encoding response")

		return
	}

	w.Header().Set("Content-Type", "application/json")
	w.WriteHeader(status)
	w.Write(out)
}

func writeError(w http.ResponseWriter, status int, message string) {
	writeJSON(w, status, map[string]string{"error": message})
}

func numberOrString(v any) string {
	switch t := v.(type) {
	case json.Number:
		return t.String()
	case string:
		return t
	case nil:
		return ""
	default:
		return fmt.Sprintf("%v", t)
	}
}
