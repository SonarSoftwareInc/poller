<?php

namespace Poller\Web\Services;

use PDO;

class Database
{
    //Settings
    const SONAR_URL = 'SONAR_URL';
    const POLLER_API_KEY = 'POLLER_API_KEY';
    const LOG_EXCEPTIONS = 'LOG_EXCEPTIONS';

    //Credential types
    const MIKROTIK_API = 'MIKROTIK_API';
    const NETONIX_SSH = 'NETONIX_SSH';
    const UBIQUITI_TOUGHSWITCH_SSH = 'UBIQUITI_TOUGHSWITCH_SSH';
    const UBIQUITI_UFIBER_OLT_HTTPS = 'UBIQUITI_UFIBER_OLT_HTTPS';
    const CALIX_AXOS_SSH = 'CALIX_AXOS_SSH';

    private $translations = [
        self::MIKROTIK_API => 'MikroTik API (SSL)',
        self::NETONIX_SSH => 'Netonix SSH',
        self::UBIQUITI_TOUGHSWITCH_SSH => 'Ubiquiti ToughSwitch SSH',
        self::UBIQUITI_UFIBER_OLT_HTTPS => 'Ubiquiti UFiber OLT HTTPS',
        self::CALIX_AXOS_SSH  => 'Calix AXOS SSH',
    ];

    private PDO $dbh;

    /**
     * The settings database. SONAR_POLLER_DATABASE_PATH overrides the default so the test suite
     * does not open the poller's real settings.
     */
    public static function path(): string
    {
        $override = getenv('SONAR_POLLER_DATABASE_PATH');
        if ($override !== false && $override !== '') {
            return $override;
        }
        return __DIR__ . '/../../../permanent_config/database';
    }
    public function __construct()
    {
        $cnf = [
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ];
        $this->dbh = new PDO('sqlite:' . self::path(), null, null, $cnf);
        $this->createTablesIfRequired();
    }

    public function get(string $key):?string
    {
        $query = <<<SQL
SELECT value
FROM settings
WHERE key = ?
SQL;

        $statement = $this->dbh->prepare($query);
        $statement->execute([trim($key)]);
        $result = $statement->fetch();
        if (!$result) {
            return null;
        }
        return $result['value'];
    }

    public function set(string $key, string $value)
    {
        if ($this->get($key) === null) {
            $query = <<<SQL
INSERT INTO settings (value, key) VALUES(?, ?);
SQL;
        } else {
            $query = <<<SQL
UPDATE settings SET value = ? WHERE key = ?
SQL;
        }

        // The value column was created with the type name STRING, which SQLite gives numeric
        // affinity: text that looks like a number ("007", "1e3") would be stored as that number.
        // A value bound as a blob is stored exactly as given and is still read back as a string.
        $statement = $this->dbh->prepare($query);
        $statement->bindValue(1, $value, PDO::PARAM_LOB);
        $statement->bindValue(2, $key);
        return $statement->execute();
    }

    public function isValidCredentialType(string $type):bool
    {
        return isset($this->translations[$type]);
    }

    public function getAllCredentials():array
    {
        $query = <<<SQL
SELECT * from credentials ORDER BY type ASC;
SQL;
        $statement = $this->dbh->prepare($query);
        $statement->execute();
        $result = $statement->fetchAll();
        foreach ($result as $key => $value) {
            $type = $value['type'];
            $result[$key]['english_type'] = $this->translations[$type];
        }
        return $result;
    }

    public function getCredential(string $type):?array
    {
        $query = <<<SQL
SELECT username, password, port
FROM credentials
WHERE type = ?
SQL;
        $statement = $this->dbh->prepare($query);
        $statement->execute([trim($type)]);
        $result = $statement->fetch();
        if (!$result) {
            return null;
        }
        return $result;
    }

    public function setCredential(string $type, string $username, string $password, int $port)
    {
        if ($this->getCredential($type) === null) {
            $query = <<<SQL
INSERT INTO credentials (username, password, port, type) VALUES(?, ?, ?, ?);
SQL;
        } else {
            $query = <<<SQL
UPDATE credentials SET username = ?, password = ?, port = ? WHERE type = ?
SQL;
        }

        // Bound as blobs for the same reason as in set(): these columns have numeric affinity, so
        // a username or password such as "00123" would otherwise be stored as the number 123.
        $statement = $this->dbh->prepare($query);
        $statement->bindValue(1, $username, PDO::PARAM_LOB);
        $statement->bindValue(2, $password, PDO::PARAM_LOB);
        $statement->bindValue(3, (int)$port, PDO::PARAM_INT);
        $statement->bindValue(4, $type);
        return $statement->execute();
    }

    public function deleteCredential(string $type)
    {
        $query = <<<SQL
DELETE from credentials WHERE type = ?
SQL;
        $statement = $this->dbh->prepare($query);
        $statement->execute([trim($type)]);
    }

    private function createTablesIfRequired()
    {
        $query = <<<SQL
CREATE TABLE IF NOT EXISTS
 settings (
    key STRING PRIMARY KEY,
    value STRING NOT NULL
) WITHOUT ROWID;
SQL;

        $this->dbh->exec($query);

        $query = <<<SQL
CREATE TABLE IF NOT EXISTS
 credentials (
    type STRING PRIMARY KEY,
    username STRING NOT NULL,
    password STRING NOT NULL,
    port INTEGER NOT NULL
) WITHOUT ROWID;
SQL;

        $this->dbh->exec($query);
    }
}
