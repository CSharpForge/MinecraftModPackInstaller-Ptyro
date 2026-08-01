<?php

use Illuminate\Support\Facades\Route;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Http\Controllers\SearchController;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Http\Controllers\InstallController;

Route::get('/search', [SearchController::class, 'search']);
Route::get('/mods/{modId}/files', [SearchController::class, 'files']);
Route::get('/mods/{modId}', [SearchController::class, 'lookupById']);

Route::post('/servers/{server}/install', [InstallController::class, 'store']);
Route::get('/servers/{server}/install/latest', [InstallController::class, 'latest']);
Route::get('/servers/{server}/install/{jobId}', [InstallController::class, 'status']);
