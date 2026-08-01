<?php

namespace Pterodactyl\Http\Controllers\Admin\Extensions\modpackinstaller;

use Illuminate\View\View;
use Illuminate\View\Factory as ViewFactory;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Http\Requests\Admin\AdminFormRequest;
use Illuminate\Http\RedirectResponse;

use Pterodactyl\BlueprintFramework\Libraries\ExtensionLibrary\Admin\BlueprintAdminLibrary as BlueprintExtensionLibrary;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Models\ModpackInstallJob;

class modpackinstallerExtensionController extends Controller
{
    public function __construct(
        private ViewFactory $view,
        private BlueprintExtensionLibrary $blueprint,
    ) {
    }

    public function index(): View
    {
        $apiKey = $this->blueprint->dbGet('modpackinstaller', 'config:curseforge_api_key', '');
        $modrinthEnabled = $this->blueprint->dbGet('modpackinstaller', 'config:modrinth_enabled', '1') !== '0';
        $ftbEnabled = $this->blueprint->dbGet('modpackinstaller', 'config:ftb_enabled', '1') !== '0';
        $directUrlEnabled = $this->blueprint->dbGet('modpackinstaller', 'config:direct_url_enabled', '0') !== '0';

        $jobs = ModpackInstallJob::query()
            ->with('server:id,uuidShort,name')
            ->latest('id')
            ->limit(25)
            ->get();

        return $this->view->make('admin.extensions.modpackinstaller.index', [
            'apiKey' => $apiKey,
            'modrinthEnabled' => $modrinthEnabled,
            'ftbEnabled' => $ftbEnabled,
            'directUrlEnabled' => $directUrlEnabled,
            'jobs' => $jobs,
            'root' => '/admin/extensions/modpackinstaller',
            'blueprint' => $this->blueprint,
        ]);
    }

    /**
     * @throws \Pterodactyl\Exceptions\Model\DataValidationException
     * @throws \Pterodactyl\Exceptions\Repository\RecordNotFoundException
     */
    public function update(modpackinstallerSettingsFormRequest $request): RedirectResponse
    {
        $this->blueprint->dbSet('modpackinstaller', 'config:curseforge_api_key', trim((string) $request->input('curseforge_api_key')));
        $this->blueprint->dbSet('modpackinstaller', 'config:modrinth_enabled', $request->boolean('modrinth_enabled') ? '1' : '0');
        $this->blueprint->dbSet('modpackinstaller', 'config:ftb_enabled', $request->boolean('ftb_enabled') ? '1' : '0');
        $this->blueprint->dbSet('modpackinstaller', 'config:direct_url_enabled', $request->boolean('direct_url_enabled') ? '1' : '0');

        return redirect()->route('admin.extensions.modpackinstaller.index');
    }
}

class modpackinstallerSettingsFormRequest extends AdminFormRequest
{
    public function rules(): array
    {
        return [
            'curseforge_api_key' => 'nullable|string|max:191',
            'modrinth_enabled' => 'nullable|boolean',
            'ftb_enabled' => 'nullable|boolean',
            'direct_url_enabled' => 'nullable|boolean',
        ];
    }

    public function attributes(): array
    {
        return [
            'curseforge_api_key' => 'CurseForge API key',
            'modrinth_enabled' => 'Modrinth enabled',
            'ftb_enabled' => 'FTB enabled',
            'direct_url_enabled' => 'Direct URL enabled',
        ];
    }
}
