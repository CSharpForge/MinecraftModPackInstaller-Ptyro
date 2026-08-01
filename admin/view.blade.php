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
          <h3 class="box-title">CurseForge API key</h3>
        </div>
        <div class="box-body">
          <div class="col-xs-12">
            <label class="control-label text-truncate">API key</label>

            <input
              type="password"
              name="curseforge_api_key"
              id="curseforge_api_key"
              value="{{ $apiKey }}"
              placeholder="Paste your CurseForge (Eternal/Overwolf) API key"
              class="form-control"
            />

            <p class="text-muted small">
              Required for modpack search &amp; install. Generate one from the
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
              <label>
                <input type="checkbox" name="modrinth_enabled" value="1" {{ $modrinthEnabled ? 'checked' : '' }} />
                Enable Modrinth as a modpack source
              </label>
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
