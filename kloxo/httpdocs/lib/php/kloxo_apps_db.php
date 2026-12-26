<?php

declare(strict_types=1);

/**
 * Click Install databases are ordinary panel databases.
 *
 * The runner (root, no web request) creates each app database through the same
 * code as Databases > Add Database, with the owning client as the parent:
 * a `mysqldb` row under the client, the MariaDB database + user (grants on that
 * database only), the client's database quota counter, per-database SQL Manager
 * as the database's own user, panel backups. Delete goes through the same
 * delete path, so nothing is left in the panel or MariaDB.
 *
 * Kloxo CP is licensed under AGPLv3 (see LICENSE).
 */
final class KloxoAppsPanelDb
{
    /** @var (callable(string):bool)|null test hook: is this MariaDB user name already used by a panel database? */
    public static $usernameTaken = null;

    /** @var (callable(string):?object)|null test hook: client nname => Client object (or null) */
    public static $clientLoader = null;

    /** Short, readable part of the database name per app (default: first four letters of the id). */
    private const SHORT = array(
        'wordpress' => 'wp', 'dokuwiki' => 'doku', 'joomla' => 'jml', 'drupal' => 'dru', 'nextcloud' => 'nc',
        'phpbb' => 'bb', 'matomo' => 'mat', 'mediawiki' => 'mw', 'prestashop' => 'ps', 'moodle' => 'mdl',
    );

    /** @return array<string,callable> dependencies for KloxoApps::install */
    public static function deps(): array
    {
        return array(
            'dbNames' => array(self::class, 'names'),
            'createDb' => array(self::class, 'create'),
            'dropDb' => array(self::class, 'drop'),
        );
    }

    /**
     * Database name as the panel builds it for a client (first 15 characters of the
     * client name, "_", the rest), plus a MariaDB user name and a password.
     *
     * @return array{0:string,1:string,2:string} name, user, password
     */
    public static function names(string $client, string $appId): array
    {
        $client = trim($client);
        $short = self::SHORT[$appId] ?? substr(preg_replace('/[^a-z]/', '', strtolower($appId)) ?? '', 0, 4);
        if ($short === '') {
            $short = 'app';
        }
        $isAdmin = ($client === 'admin');
        $tries = 0;
        do {
            $suffix = $short . '_' . KloxoApps::randomString(6, '0123456789abcdef');
            $name = ($isAdmin ? 'admin' : substr($client, 0, 15)) . '_' . $suffix;
            $name = substr($name, 0, 63);
            if (!class_exists('KloxoMariadb', false)) {
                require_once __DIR__ . '/kloxo_mariadb.php';
            }
            if (!KloxoMariadb::ident($name)) {
                throw new KloxoAppsException(
                    'The account name "' . $client . '" cannot be used in database names. Create the database by hand in Databases.',
                    'bad_db_name'
                );
            }
            $user = substr($name, 0, 15);
            if (self::userTaken($user)) {
                $user = substr($short, 0, 4) . '_' . KloxoApps::randomString(10, '0123456789abcdef');
            }
            if (!self::userTaken($user) && !self::nameTaken($name)) {
                return array($name, $user, KloxoApps::randomString(24, 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789'));
            }
        } while (++$tries < 10);

        throw new KloxoAppsException('Could not find a free database name. Try again.', 'failed');
    }

    /**
     * Add the database through the panel's own Add Database path.
     * The extra $client argument is what KloxoApps::install passes after the usual three.
     */
    public static function create(string $name, string $user, string $pass, string $client = ''): void
    {
        $owner = self::loadClient($client);
        $prev = $GLOBALS['login'] ?? null;
        $GLOBALS['login'] = $owner;
        try {
            $isAdmin = $owner->isAdmin();
            $param = array(
                'nname' => $isAdmin ? $name : substr($name, strlen(substr($client, 0, 15)) + 1),
                'dbpassword' => $pass,
                'username' => $user,
                'clientname_as_prefix' => 'on',
                'syncserver' => 'localhost',
            );
            do_desc_add($owner, 'mysqldb', $param);
            $list = isset($owner->mysqldb_l) && is_array($owner->mysqldb_l) ? $owner->mysqldb_l : array();
            $obj = $list[$name] ?? null;
            if (!is_object($obj)) {
                throw new KloxoAppsException('The panel did not accept the database name.', 'failed');
            }
            // The panel derives the user from the name (first 15 characters); keep ours when it differs.
            $obj->username = $user;
            kloxo_finish_list_adds($owner, 'mysqldb');
            if (!self::rowExists($name)) {
                throw new KloxoAppsException('The database was not registered in the panel.', 'failed');
            }
        } finally {
            $GLOBALS['login'] = $prev;
        }
    }

    /** Delete through the panel path (drops MariaDB database + user, the row and the quota count). */
    public static function drop(string $name, string $user = '', string $client = ''): void
    {
        $owner = self::loadClient($client);
        $prev = $GLOBALS['login'] ?? null;
        $GLOBALS['login'] = $owner;
        try {
            // A failed create may have left an unsaved object in the list; make sure it is loaded either way.
            do_desc_delete($owner, 'mysqldb', array($name));
            kloxo_finish_list_delete($owner, 'mysqldb', array($name));
            if (self::rowExists($name)) {
                throw new KloxoAppsException('The database row could not be removed.', 'failed');
            }
        } finally {
            $GLOBALS['login'] = $prev;
        }
    }

    // ---- helpers ---------------------------------------------------------

    private static function loadClient(string $client): object
    {
        $client = trim($client);
        if ($client === '' || preg_match('/^[A-Za-z0-9._-]{1,64}$/', $client) !== 1) {
            throw new KloxoAppsException('The site owner is not a panel account.', 'bad_target');
        }
        if (self::$clientLoader !== null) {
            $c = (self::$clientLoader)($client);
        } else {
            $c = new Client(null, null, $client);
            $c->get();
            $rows = (new Sqlite(null, 'client'))->getRows('nname', $client, array('nname'));
            if (!is_array($rows) || !isset($rows[0])) {
                $c = null;
            }
        }
        if (!is_object($c)) {
            throw new KloxoAppsException('The site owner is not a panel account.', 'bad_target');
        }

        return $c;
    }

    private static function userTaken(string $user): bool
    {
        if (self::$usernameTaken !== null) {
            return (bool) (self::$usernameTaken)($user);
        }
        $rows = (new Sqlite(null, 'mysqldb'))->getRows('username', $user, array('nname'));

        return is_array($rows) && count($rows) > 0;
    }

    private static function nameTaken(string $name): bool
    {
        // With the test hook set there is no SQLite to ask.
        return self::$usernameTaken === null && self::rowExists($name);
    }

    private static function rowExists(string $name): bool
    {
        $rows = (new Sqlite(null, 'mysqldb'))->getRows('nname', $name, array('nname'));

        return is_array($rows) && count($rows) > 0;
    }
}
