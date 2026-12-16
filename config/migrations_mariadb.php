<?php

// Migrations du déploiement Docker (MariaDB). Utilisation :
//   php bin/console doctrine:migrations:migrate --configuration=config/migrations_mariadb.php
return [
    'migrations_paths' => ['DoctrineMigrationsMariaDb' => __DIR__.'/../migrations_mariadb'],
    'table_storage' => ['table_name' => 'doctrine_migration_versions'],
];
