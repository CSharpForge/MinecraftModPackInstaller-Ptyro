import React, { useRef, useState } from 'react';
import http, { httpErrorToHuman } from '@/api/http';

interface Props {
    base: string;
    uuid: string;
    /** File input `accept` attribute, e.g. '.zip,.mrpack' or '.jar' - also shown as a hint. */
    accept: string;
    /** What's being uploaded, for the dropzone's own copy - e.g. 'a modpack zip' or 'a mod jar'. */
    label: string;
    disabled?: boolean;
    onUploaded: (uploadId: string, fileName: string) => void;
    onError: (message: string) => void;
    onDisabled: () => void;
}

/**
 * Drag-and-drop (or click-to-pick) local file upload, shared by
 * ModpacksSection (a modpack zip/.mrpack) and ModsSection (a bare mod jar) -
 * both just POST the picked file to UploadController and hand the returned
 * upload_id/file_name back to the caller, which then drives the existing
 * preview/install flow with source: 'upload' exactly like it already does
 * for 'direct_url'.
 */
export default ({ base, uuid, accept, label, disabled, onUploaded, onError, onDisabled }: Props) => {
    const inputRef = useRef<HTMLInputElement>(null);
    const [dragOver, setDragOver] = useState(false);
    const [uploading, setUploading] = useState(false);

    const busy = disabled || uploading;

    const upload = (file: File) => {
        setUploading(true);
        const formData = new FormData();
        formData.append('file', file);

        http.post(`${base}/servers/${uuid}/uploads`, formData, {
            headers: { 'Content-Type': 'multipart/form-data' },
        })
            .then(({ data }) => onUploaded(data.upload_id, data.file_name))
            .catch((error) => {
                const reason = error?.response?.data?.error;
                if (error?.response?.status === 409 && reason === 'upload_disabled') {
                    onDisabled();
                } else if (error?.response?.status === 422 && reason === 'unsupported_file_type') {
                    onError(`Unsupported file type for ${label} - expected ${accept}.`);
                } else if (error?.response?.status === 422) {
                    onError(`That file is too large to upload.`);
                } else {
                    onError(httpErrorToHuman(error));
                }
            })
            .then(() => setUploading(false));
    };

    const handleFiles = (files: FileList | null) => {
        const file = files?.[0];
        if (file) upload(file);
    };

    return (
        <div
            onDragOver={(e) => {
                e.preventDefault();
                if (!busy) setDragOver(true);
            }}
            onDragLeave={() => setDragOver(false)}
            onDrop={(e) => {
                e.preventDefault();
                setDragOver(false);
                if (!busy) handleFiles(e.dataTransfer.files);
            }}
            onClick={() => !busy && inputRef.current?.click()}
            role="button"
            aria-label={`Upload ${label}`}
            style={{
                border: `2px dashed ${dragOver ? '#2563eb' : '#2a2e3f'}`,
                borderRadius: '6px',
                padding: '2rem 1rem',
                textAlign: 'center',
                background: dragOver ? '#161a2c' : '#101322',
                color: '#9aa1b1',
                cursor: busy ? 'not-allowed' : 'pointer',
                marginBottom: '1rem',
                maxWidth: '32rem',
            }}
        >
            <input
                ref={inputRef}
                type="file"
                accept={accept}
                disabled={busy}
                onChange={(e) => handleFiles(e.target.files)}
                style={{ display: 'none' }}
            />
            {uploading ? (
                <span>Uploading...</span>
            ) : (
                <>
                    <div style={{ marginBottom: '0.25rem' }}>Drag and drop {label} here, or click to choose a file</div>
                    <div style={{ fontSize: '0.8rem' }}>Accepted: {accept}</div>
                </>
            )}
        </div>
    );
};
