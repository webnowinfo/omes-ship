<?php

return [
    'current' => 'v0.29.3',
    'archive_url' => env('UPDATE_ARCHIVE_URL', 'https://github.com/Mes-Open/OpenMes/archive/refs/tags/{version}.zip'),

    /*
     * Online self-update (Admin → update check / apply). Off by default in this
     * build: it needs internet access (getopenmes.com, github.com), and applying
     * an update copies the upstream OpenMES release over the installation, which
     * would overwrite local customisations. Upgrade by deploying a new build of
     * this repository instead. Set OPENMES_UPDATES_ENABLED=true to restore the
     * upstream behaviour.
     */
    'updates_enabled' => (bool) env('OPENMES_UPDATES_ENABLED', false),
];
