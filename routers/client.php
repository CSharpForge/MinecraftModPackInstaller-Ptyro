<?php

use Illuminate\Support\Facades\Route;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Http\Controllers\SearchController;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Http\Controllers\ModrinthSearchController;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Http\Controllers\InstallController;

Route::get('/search', [SearchController::class, 'search']);
Route::get('/mods/{modId}/files', [SearchController::class, 'files']);
Route::get('/mods/{modId}', [SearchController::class, 'lookupById']);

Route::get('/modrinth/search', [ModrinthSearchController::class, 'search']);
Route::get('/modrinth/projects/{idOrSlug}/versions', [ModrinthSearchController::class, 'versions']);
Route::get('/modrinth/projects/{idOrSlug}', [ModrinthSearchController::class, 'lookup']);

Route::post('/servers/{server}/install', [InstallController::class, 'store']);
Route::post('/servers/{server}/install/preview', [InstallController::class, 'preview']);
Route::post('/servers/{server}/install/uninstall', [InstallController::class, 'uninstall']);
Route::post('/servers/{server}/install/rollback', [InstallController::class, 'rollback']);
Route::get('/servers/{server}/install/history', [InstallController::class, 'history']);
Route::get('/servers/{server}/install/latest', [InstallController::class, 'latest']);
Route::get('/servers/{server}/install/{jobId}', [InstallController::class, 'status']);
