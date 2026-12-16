<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');
    Route::livewire('blocked', 'pages::blocked')->name('blocked');

    Route::livewire('installations/{installation}', 'pages::installations.show')->name('installations.show');
    Route::livewire('installations/{installation}/board', 'pages::installations.board')->name('installations.board');
    Route::livewire('installations/{installation}/work-items', 'pages::installations.work-items')->name('installations.work-items');
    Route::livewire('installations/{installation}/projects', 'pages::installations.projects')->name('installations.projects');
    Route::livewire('installations/{installation}/repo-groups', 'pages::installations.repo-groups')->name('installations.repo-groups');
    Route::livewire('installations/{installation}/repos', 'pages::installations.repos')->name('installations.repos');
    Route::livewire('installations/{installation}/blocked', 'pages::installations.blocked')->name('installations.blocked');
    Route::livewire('installations/{installation}/directives', 'pages::installations.directives')->name('installations.directives');
    Route::livewire('installations/{installation}/sync-history', 'pages::installations.sync-history')->name('installations.sync-history');
    Route::livewire('installations/{installation}/sync-health', 'pages::installations.sync-health')->name('installations.sync-health');

    Route::livewire('work-items/{workItem}', 'pages::work-items.show')->name('work-items.show');
    Route::livewire('features/{feature}', 'pages::features.show')->name('features.show');
    Route::livewire('projects/{project}', 'pages::projects.show')->name('projects.show');
});

require __DIR__.'/settings.php';
