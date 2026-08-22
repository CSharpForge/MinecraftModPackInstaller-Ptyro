<form id="config-form" action="" method="POST">
  <script>
    document.addEventListener("DOMContentLoaded", function () {showSaveButton()});
    function showSaveButton() {
      const mpi_configForm = document.getElementById("config-form");
      const mpi_saveOverlay = document.getElementById("save-overlay");

      mpi_configForm.addEventListener("change", function () {
        mpi_saveOverlay.style.display = "inline";
        setTimeout(() => {
          mpi_saveOverlay.style.bottom = "10px";
        }, 100)
      });
    }
  </script>

  <div id="save-overlay">{{ csrf_field() }}<button type="submit" name="_method" value="PATCH" style="transition: background-color .3s;" class="btn btn-primary btn-sm">Apply Changes</button></div>
  <style>#save-overlay {display: none;position: fixed;transition: bottom 1s;bottom: -200px;z-index: 500;}</style>

  <div class="row">
    <div class="col-xs-12 col-md-6">
      <div class="box box-primary">
        <div class="box-header with-border">
          <h3 class="box-title">CurseForge API key (advanced)</h3>
        </div>
        <div class="box-body">
          <div class="col-xs-12">
            <label class="control-label text-truncate">API key</label>

            <input
              type="password"
              name="curseforge_api_key"
              id="curseforge_api_key"
              value="{{ $apiKey }}"
              placeholder="Optional - leave blank to use the built-in CurseForge proxy"
              class="form-control"
            />

            <p class="text-muted small">
              CurseForge modpack search &amp; install work out of the box via this
              extension's own CurseForge proxy - no key required. Paste your own
              key here only if you'd rather bypass the proxy and talk to CurseForge
              directly (e.g. self-hosting, or the proxy being unreachable). Generate
              one from the
              <a href="https://console.curseforge.com" target="_blank" rel="noopener noreferrer">CurseForge Console</a>.
              This key is never sent to the client dashboard.
            </p>
          </div>
        </div>
      </div>
    </div>

    <div class="col-xs-12 col-md-6">
      <div class="box box-primary">
        <div class="box-header with-border">
          <h3 class="box-title">Modrinth</h3>
        </div>
        <div class="box-body">
          <div class="col-xs-12">
            <div class="checkbox">
              <input type="checkbox" name="modrinth_enabled" id="modrinth_enabled" value="1" {{ $modrinthEnabled ? 'checked' : '' }} />
              <label for="modrinth_enabled">Enable Modrinth as a modpack source</label>
            </div>

            <p class="text-muted small">
              Modrinth's API is mostly keyless, so no API key is required here. Disable this to hide
              Modrinth from the dashboard's search without needing a redeploy.
            </p>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="row">
    <div class="col-xs-12 col-md-6">
      <div class="box box-primary">
        <div class="box-header with-border">
          <h3 class="box-title">FTB</h3>
        </div>
        <div class="box-body">
          <div class="col-xs-12">
            <div class="checkbox">
              <input type="checkbox" name="ftb_enabled" id="ftb_enabled" value="1" {{ $ftbEnabled ? 'checked' : '' }} />
              <label for="ftb_enabled">Enable FTB (Feed The Beast) as a modpack source</label>
            </div>

            <p class="text-muted small">
              FTB's public API (modpacks.ch) is keyless, so no API key is required here. FTB is
              packs-only - it doesn't add anything to the Mods tab.
            </p>
          </div>
        </div>
      </div>
    </div>

    <div class="col-xs-12 col-md-6">
      <div class="box box-danger">
        <div class="box-header with-border">
          <h3 class="box-title">Direct URL</h3>
        </div>
        <div class="box-body">
          <div class="col-xs-12">
            <div class="checkbox">
              <input type="checkbox" name="direct_url_enabled" id="direct_url_enabled" value="1" {{ $directUrlEnabled ? 'checked' : '' }} />
              <label for="direct_url_enabled">Allow installing from a directly-pasted URL</label>
            </div>

            <p class="text-muted small">
              Lets a server owner paste a URL (a modpack zip on the Modpacks tab, or a single mod jar
              on the Mods tab) instead of searching a platform. This makes the panel fetch a URL the
              user - not you - controls; private-network/loopback/link-local addresses are always
              blocked regardless of this setting, but this is still a wider attack surface than the
              other sources. Off by default - only enable it if you trust your users with this.
            </p>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="row">
    <div class="col-xs-12">
      <div class="box box-primary">
        <div class="box-header with-border">
          <h3 class="box-title">File upload</h3>
        </div>
        <div class="box-body">
          <div class="col-xs-12">
            <div class="checkbox">
              <input type="checkbox" name="upload_enabled" id="upload_enabled" value="1" {{ $uploadEnabled ? 'checked' : '' }} />
              <label for="upload_enabled">Allow installing from a drag-and-dropped/uploaded local file</label>
            </div>

            <p class="text-muted small">
              Lets a server owner drag-and-drop (or pick) a modpack zip/.mrpack on the Modpacks tab, or
              a mod jar on the Mods tab, straight from their computer instead of searching a platform or
              pasting a URL. Unlike Direct URL this makes no outbound request of its own (no SSRF
              surface) - the risk is disk usage from large/malformed uploads, not network access - so
              it's on by default.
            </p>

            <label class="control-label text-truncate">Max upload size (MB)</label>
            <input
              type="number"
              name="upload_max_file_size_mb"
              id="upload_max_file_size_mb"
              value="{{ $uploadMaxFileSizeMb }}"
              min="1"
              max="4096"
              class="form-control"
            />
            <p class="text-muted small">
              Also capped by this server's own PHP <code>upload_max_filesize</code>/<code>post_max_size</code>
              settings - raise those too if you raise this above their current value.
            </p>
          </div>
        </div>
      </div>
    </div>
  </div>
</form>

<div class="row">
  <div class="col-xs-12">
    <div class="box box-solid">
      <div class="box-header with-border">
        <h3 class="box-title">Recent installs</h3>
      </div>
      <div class="box-body table-responsive no-padding">
        <table class="table">
          <thead>
            <tr>
              <th>Server</th>
              <th>Modpack</th>
              <th>MC / Loader</th>
              <th>Status</th>
              <th>Started</th>
            </tr>
          </thead>
          <tbody>
            @forelse($jobs as $job)
              <tr>
                <td>{{ $job->server->name ?? ('#' . $job->server_id) }}</td>
                <td>{{ $job->modpack_name ?? '—' }}</td>
                <td>{{ $job->minecraft_version ?? '?' }} / {{ $job->mod_loader ?? '?' }}</td>
                <td>
                  <span class="label label-{{ $job->status === 'completed' ? 'success' : ($job->status === 'failed' ? 'danger' : 'info') }}">
                    {{ $job->status }}
                  </span>
                </td>
                <td>{{ $job->created_at }}</td>
              </tr>
            @empty
              <tr><td colspan="5">No installs yet.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
