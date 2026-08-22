<?php

use Illuminate\Support\Facades\Route;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Http\Controllers\SearchController;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Http\Controllers\ModrinthSearchController;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Http\Controllers\FtbSearchController;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Http\Controllers\InstallController;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Http\Controllers\ModController;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Http\Controllers\UploadController;

Route::get('/search', [SearchController::class, 'search']);
Route::get('/search/mods', [SearchController::class, 'searchMods']);
Route::get('/mods/{modId}/files', [SearchController::class, 'files']);
Route::get('/mods/{modId}/files/{fileId}/changelog', [SearchController::class, 'changelog']);
Route::get('/mods/{modId}', [SearchController::class, 'lookupById']);

Route::get('/modrinth/search', [ModrinthSearchController::class, 'search']);
Route::get('/modrinth/search/mods', [ModrinthSearchController::class, 'searchMods']);
Route::get('/modrinth/projects/{idOrSlug}/versions', [ModrinthSearchController::class, 'versions']);
Route::get('/modrinth/projects/{idOrSlug}', [ModrinthSearchController::class, 'lookup']);

// FTB is packs-only - no /ftb/search/mods equivalent (see FtbSearchController).
Route::get('/ftb/search', [FtbSearchController::class, 'search']);
Route::get('/ftb/projects/{idOrSlug}/versions', [FtbSearchController::class, 'versions']);
Route::get('/ftb/projects/{idOrSlug}', [FtbSearchController::class, 'lookup']);

Route::post('/servers/{server}/uploads', [UploadController::class, 'store']);

Route::get('/servers/{server}/compatibility', [InstallController::class, 'compatibility']);
Route::post('/servers/{server}/install', [InstallController::class, 'store']);
Route::post('/servers/{server}/install/preview', [InstallController::class, 'preview']);
Route::post('/servers/{server}/install/uninstall', [InstallController::class, 'uninstall']);
Route::get('/servers/{server}/install/history', [InstallController::class, 'history']);
Route::get('/servers/{server}/install/latest', [InstallController::class, 'latest']);
Route::get('/servers/{server}/install/{jobId}', [InstallController::class, 'status']);

Route::post('/servers/{server}/mods', [ModController::class, 'store']);
Route::post('/servers/{server}/mods/dependencies', [ModController::class, 'dependencies']);
Route::post('/servers/{server}/mods/uninstall', [ModController::class, 'uninstall']);
Route::get('/servers/{server}/mods/history', [ModController::class, 'history']);
Route::get('/servers/{server}/mods/latest', [ModController::class, 'latest']);
Route::get('/servers/{server}/mods/{jobId}', [ModController::class, 'status']);
