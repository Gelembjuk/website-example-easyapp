<?php

namespace App\Handlers;

/** Brings the database up to APP_VERSIONS (app/version.php): php cli.php db-migrate, and every deploy. */
class DBMigrate extends Handler {
    public function migrate(bool $force = false): array
    {
        $migrator = \App\Database\Migrate::getInstance($this->context);
        $logs = ["Code version " . APP_VERSIONS];
        $dbversion = $migrator->getVersion();
        $logs[] = "DB version " . $dbversion;

        if ($dbversion == APP_VERSIONS && !$force) {
            $logs[] = "Nothing to do";
            return $logs;
        }
        $logs = array_merge($logs, $migrator->doMigrations());
        $migrator->updateVersion(APP_VERSIONS, APP_VERSION_LABEL);
        $logs[] = "DB is now at " . APP_VERSIONS;
        return $logs;
    }
}
