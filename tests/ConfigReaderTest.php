<?php

declare(strict_types=1);

namespace kim\present\configreader\tests;

use kim\present\configreader\ConfigReader;
use kim\present\utils\itemserialize\SnbtItemSerializer;
use PHPUnit\Framework\TestCase;
use pocketmine\item\VanillaItems;

final class ConfigReaderTest extends TestCase{

    public function testMissingValueUsesDefaultSilently() : void{
        $reader = ConfigReader::fromArray(["empty" => null]);
        self::assertSame(5, $reader->int("missing", 5));
        self::assertSame(1.5, $reader->float("empty", 1.5));
        self::assertTrue($reader->bool("missing", true));
        self::assertSame("a", $reader->string("missing", "a"));
        self::assertSame([], $reader->getWarnings());
    }

    public function testInt() : void{
        $reader = ConfigReader::fromArray(["a" => 3, "b" => "7", "c" => 4.0, "d" => 1.5, "e" => "x", "f" => -5, "g" => 500]);
        self::assertSame(3, $reader->int("a", 0));
        self::assertSame(7, $reader->int("b", 0));
        self::assertSame(4, $reader->int("c", 0));
        self::assertSame(0, $reader->int("d", 0));
        self::assertSame(0, $reader->int("e", 0));
        self::assertSame(0, $reader->int("f", 1, min: 0));
        self::assertSame(100, $reader->int("g", 1, max: 100));
        self::assertSame([
            "'d' must be an integer, using the default value (0)",
            "'e' must be an integer, using the default value (0)",
            "'f' must be at least 0, using 0",
            "'g' must be at most 100, using 100"
        ], $reader->getWarnings());
    }

    public function testFloat() : void{
        $reader = ConfigReader::fromArray(["a" => 2, "b" => "0.5", "c" => [], "d" => 2.5]);
        self::assertSame(2.0, $reader->float("a", 0.0));
        self::assertSame(0.5, $reader->float("b", 0.0));
        self::assertSame(1.0, $reader->float("c", 1.0));
        self::assertSame(1.0, $reader->float("d", 0.0, 0.0, 1.0));
        self::assertCount(2, $reader->getWarnings());
    }

    public function testSecondsToTicks() : void{
        self::assertSame(5, ConfigReader::secondsToTicks(0.25));
        self::assertSame(3, ConfigReader::secondsToTicks(0.15));
        self::assertSame(1, ConfigReader::secondsToTicks(0.01));
        self::assertSame(6000, ConfigReader::secondsToTicks(300));
        $this->expectException(\InvalidArgumentException::class);
        ConfigReader::secondsToTicks(INF);
    }

    public function testTicks() : void{
        $reader = ConfigReader::fromArray(["a" => 0.25, "b" => -1, "c" => 3600, "d" => "slow"]);
        self::assertSame(5, $reader->ticks("a", 1));
        self::assertSame(1, $reader->ticks("b", 1, min: 1));
        self::assertSame(0x7fff, $reader->ticks("c", 1, max: 0x7fff));
        self::assertSame(20, $reader->ticks("d", 1));
        self::assertSame(20, $reader->ticks("missing", 1));
        self::assertCount(3, $reader->getWarnings());
    }

    public function testBool() : void{
        $reader = ConfigReader::fromArray(["a" => false, "b" => "Yes", "c" => "off", "d" => 1]);
        self::assertFalse($reader->bool("a", true));
        self::assertTrue($reader->bool("b", false));
        self::assertFalse($reader->bool("c", true));
        self::assertTrue($reader->bool("d", true));
        self::assertSame(["'d' must be true or false, using the default value (true)"], $reader->getWarnings());
    }

    public function testStringAndChoice() : void{
        $reader = ConfigReader::fromArray(["a" => "eng", "b" => "", "c" => 10, "d" => "KOR", "e" => "jpn"]);
        self::assertSame("eng", $reader->string("a", "x"));
        self::assertSame("x", $reader->string("b", "x"));
        self::assertSame("", $reader->string("b", "x", allowEmpty: true));
        self::assertSame("10", $reader->string("c", "x"));
        self::assertSame("kor", $reader->choice("d", ["eng", "kor"], "eng"));
        self::assertSame("eng", $reader->choice("e", ["eng", "kor"], "eng"));
        self::assertCount(2, $reader->getWarnings());
    }

    public function testStringList() : void{
        $reader = ConfigReader::fromArray(["a" => ["cl", 1, [], ""], "b" => "one", "c" => 5]);
        self::assertSame(["cl", "1"], $reader->stringList("a"));
        self::assertSame(["one"], $reader->stringList("b"));
        self::assertSame(["x"], $reader->stringList("c", ["x"]));
        self::assertCount(3, $reader->getWarnings());
    }

    public function testSectionSharesWarningsAndPrefixesKeys() : void{
        $reader = ConfigReader::fromArray(["command" => ["children" => ["list" => ["name" => []]]], "bad" => 1]);
        $list = $reader->section("command")->section("children")->section("list");
        self::assertSame("command.children.list", $list->getPath());
        self::assertSame("List", $list->string("name", "List"));
        self::assertSame([], $reader->section("bad")->getKeys());
        self::assertSame(["list"], $reader->section("command")->section("children")->getKeys());
        self::assertSame([
            "'command.children.list.name' must be a string, using the default value \"List\"",
            "'bad' must be a section of keys and values, ignoring it"
        ], $reader->getWarnings());
    }

    public function testItem() : void{
        $reader = ConfigReader::fromArray(["a" => "minecraft:torch", "b" => "not_an_item", "c" => ["torch", "nope", "diamond"]]);
        self::assertTrue(VanillaItems::DIAMOND()->equals(ConfigReader::parseItem("diamond") ?? VanillaItems::AIR()));
        self::assertSame("Torch", $reader->item("a")?->getVanillaName());
        self::assertNull($reader->item("b"));
        self::assertCount(2, $reader->itemList("c"));
        self::assertCount(2, $reader->getWarnings());
    }

    public function testSnbtItem() : void{
        $sword = VanillaItems::DIAMOND_SWORD()->setCustomName("Excalibur");
        $reader = ConfigReader::fromArray([
            "a" => SnbtItemSerializer::serialize($sword),
            "b" => "{Name:",
            "c" => [SnbtItemSerializer::serialize(VanillaItems::APPLE()->setCount(3)), "{oops}"]
        ]);
        $item = $reader->item("a");
        self::assertNotNull($item);
        self::assertTrue($sword->equalsExact($item));
        self::assertNull($reader->item("b"));
        $items = $reader->itemList("c");
        self::assertCount(1, $items);
        self::assertSame(3, $items[0]->getCount());
        self::assertCount(2, $reader->getWarnings());
    }

    public function testToEnvName() : void{
        self::assertSame("COMMAND_MAXCOUNT", ConfigReader::toEnvName("command.max-count"));
        self::assertSame("UPDATEDELAY", ConfigReader::toEnvName("update-delay"));
        self::assertSame("INVENTORY_MONITOR", ConfigReader::toEnvName("Inventory Monitor"));
        self::assertSame("MY_PLUGIN", ConfigReader::toEnvName("my_plugin"));
    }

    public function testEnvIsReadBeforeConfig() : void{
        $reader = ConfigReader::fromArray([
            "update-delay" => 0.25,
            "max-commands" => 100,
            "command" => ["name" => "chunkloader", "aliases" => ["cl"]],
            "enabled" => false
        ])->withEnv("ChunkLoader", [
            "CHUNKLOADER_UPDATEDELAY" => "1.5",
            "CHUNKLOADER_COMMAND_NAME" => "loader",
            "CHUNKLOADER_COMMAND_ALIASES" => "a, b",
            "CHUNKLOADER_ENABLED" => "yes",
            "CHUNKLOADER_EXTRA" => "7",
            "OTHER_MAXCOMMANDS" => "1",
            "MAXCOMMANDS" => "2"
        ]);
        self::assertSame(30, $reader->ticks("update-delay", 0.25));
        self::assertSame(100, $reader->int("max-commands", 0));
        self::assertTrue($reader->bool("enabled", false));
        self::assertSame(7, $reader->int("extra", 0));
        self::assertTrue($reader->has("extra"));
        $command = $reader->section("command");
        self::assertSame("CHUNKLOADER_COMMAND_NAME", $command->getEnvName("name"));
        self::assertSame("loader", $command->string("name", "chunkloader"));
        self::assertSame(["a", "b"], $command->stringList("aliases"));
        self::assertSame("chunkloader", $command->getAll()["name"]);
        self::assertSame([], $reader->getWarnings());
    }

    public function testEnvListAndWarnings() : void{
        $reader = ConfigReader::fromArray(["a" => ["x"], "n" => 1])->withEnv("p", [
            "P_A" => '["{Name:\"minecraft:apple\",Count:1b}", "torch"]',
            "P_B" => "",
            "P_C" => "[oops",
            "P_N" => "many",
            "P_I" => "apple, torch"
        ]);
        self::assertSame(['{Name:"minecraft:apple",Count:1b}', "torch"], $reader->stringList("a"));
        self::assertCount(2, $reader->itemList("i"));
        self::assertSame([], $reader->stringList("b", ["x"]));
        self::assertSame(["d"], $reader->stringList("c", ["d"]));
        self::assertSame(1, $reader->int("n", 1));
        self::assertSame([
            "'c' (environment variable P_C) must be a JSON array or values separated with commas, ignoring it",
            "'n' (environment variable P_N) must be an integer, using the default value (1)"
        ], $reader->getWarnings());
    }

    public function testEnvIsNotReadWithoutPrefix() : void{
        $reader = ConfigReader::fromArray(["path" => "a"]);
        self::assertNull($reader->getEnvName("path"));
        self::assertSame("a", $reader->string("path", "x"));
        $this->expectException(\InvalidArgumentException::class);
        $reader->withEnv("-");
    }

    public function testSharedEnv() : void{
        $reader = ConfigReader::fromArray([
            "database" => ["type" => "sqlite", "mysql" => ["host" => "127.0.0.1", "port" => 3306, "schema" => "a"]]
        ])->withEnv("ChunkLoader", [
            "CHUNKLOADER_DATABASE_MYSQL_SCHEMA" => "chunks",
            "LIBDB_TYPE" => "mysql",
            "LIBDB_MYSQL_HOST" => "db",
            "LIBDB_MYSQL_SCHEMA" => "shared",
            "LIBDB_MYSQL_PORT" => "many"
        ]);
        $mysql = $reader->section("database")->withSharedEnv("libdb")->section("mysql");
        self::assertSame(["CHUNKLOADER_DATABASE_MYSQL_HOST", "LIBDB_MYSQL_HOST"], $mysql->getEnvNames("host"));
        self::assertSame("db", $mysql->string("host", ""));
        self::assertSame("chunks", $mysql->string("schema", ""));
        self::assertSame(3306, $mysql->int("port", 3306));
        self::assertSame(["'database.mysql.port' (environment variable LIBDB_MYSQL_PORT) must be an integer, using the default value (3306)"], $reader->getWarnings());
        self::assertSame(["CHUNKLOADER_DATABASE_TYPE"], $reader->section("database")->getEnvNames("type"));
    }

    public function testResolveConvertsToConfigTypes() : void{
        $reader = ConfigReader::fromArray([
            "type" => "sqlite",
            "worker-limit" => 1,
            "ratio" => 0.5,
            "debug" => false,
            "socket" => null,
            "mysql" => ["host" => "127.0.0.1", "port" => 3306, "init-commands" => ["SET a = 1"]],
            "maps" => [["a" => 1]]
        ], "database")->withSharedEnv("LIBDB", [
            "LIBDB_TYPE" => "mysql",
            "LIBDB_WORKERLIMIT" => "4",
            "LIBDB_RATIO" => "1.5",
            "LIBDB_DEBUG" => "on",
            "LIBDB_SOCKET" => "/run/mysqld.sock",
            "LIBDB_MYSQL_PORT" => "3307",
            "LIBDB_MYSQL_INITCOMMANDS" => '["SET a = 2", "SET b = 3"]',
            "LIBDB_MAPS_0_A" => "2"
        ]);
        self::assertSame([
            "type" => "mysql",
            "worker-limit" => 4,
            "ratio" => 1.5,
            "debug" => true,
            "socket" => "/run/mysqld.sock",
            "mysql" => ["host" => "127.0.0.1", "port" => 3307, "init-commands" => ["SET a = 2", "SET b = 3"]],
            "maps" => [["a" => 2]]
        ], $reader->resolve());
        self::assertSame([], $reader->getWarnings());
    }

    public function testEnvFile() : void{
        $file = tempnam(sys_get_temp_dir(), "config-reader");
        self::assertIsString($file);
        file_put_contents($file, "secret\n");
        try{
            $reader = ConfigReader::fromArray(["password" => "", "user" => "", "other" => "x"])->withEnv("p", [
                "P_PASSWORD_FILE" => $file,
                "P_USER" => "a",
                "P_USER_FILE" => $file,
                "P_OTHER_FILE" => $file . ".missing"
            ]);
            self::assertSame("secret", $reader->string("password", "", allowEmpty: true));
            self::assertSame("a", $reader->string("user", ""));
            self::assertSame(["Environment variables P_USER and P_USER_FILE are both set, using P_USER"], $reader->getWarnings());
            $this->expectException(\RuntimeException::class);
            $reader->string("other", "");
        }finally{
            unlink($file);
        }
    }

    public function testResolveKeepsValuesWithoutEnv() : void{
        $data = ["ports" => [25565, 19132], "ssl" => [], "init" => ["SET a = 1"], "on" => true];
        self::assertSame($data, ConfigReader::fromArray($data, "db")->withEnv("p", [])->resolve());
    }

    public function testResolveDefaultsAndUnknownEnv() : void{
        $reader = ConfigReader::fromArray(["type" => "sqlite"], "database")->withEnv("Chunk", [
            "CHUNK_DATABASE_MYSQL_SCHEMA" => "chunks",
            "CHUNK_DATABASE_TYPO" => "x",
            "CHUNK_OTHER" => "y",
            "LIBDB_TYPE" => "mysql",
            "LIBDB_MYSQL_HOST" => "db",
            "LIBDB_MYSQL_PORT" => "3307",
            "LIBDB_MYSQL_SSL" => "on",
            "LIBDB_MYSQL_INITCOMMANDS" => "SET a = 1,",
            "LIBDB_WORKERLIMIT" => "1",
            "LIBDB_MYSQL_TYPO_FILE" => "/nope"
        ])->withSharedEnv("LibDB");
        self::assertSame([
            "type" => "mysql",
            "mysql" => ["host" => "db", "port" => 3307, "schema" => "chunks", "ssl" => true, "init-commands" => ["SET a = 1"]]
        ], $reader->resolve([
            "type" => "sqlite",
            "mysql" => ["host" => "127.0.0.1", "port" => 3306, "schema" => "pmmp", "ssl" => false, "init-commands" => []]
        ]));
        self::assertSame([
            "'database.mysql.init-commands' (environment variable LIBDB_MYSQL_INITCOMMANDS) has an empty or invalid entry at 1, skipping it",
            "Environment variable CHUNK_DATABASE_TYPO matches no key of 'database', ignoring it",
            "Environment variable LIBDB_WORKERLIMIT matches no key of 'database', ignoring it",
            "Environment variable LIBDB_MYSQL_TYPO_FILE matches no key of 'database', ignoring it"
        ], $reader->getWarnings());
        self::assertSame("LIBDB_MYSQL_HOST", $reader->getAppliedEnv()["database.mysql.host"]);
        self::assertSame("CHUNK_DATABASE_MYSQL_SCHEMA", $reader->getAppliedEnv()["database.mysql.schema"]);
    }

    public function testResolveDoesNotLeakValues() : void{
        $reader = ConfigReader::fromArray(["password" => 123456, "ssl" => ["ca" => "a"]], "db")->withSharedEnv("S", [
            "S_PASSWORD" => "s3cr3t",
            "S_SSL" => "false"
        ]);
        self::assertSame(["password" => 123456, "ssl" => ["ca" => "a"]], $reader->resolve());
        self::assertSame([
            "'db.password' (environment variable S_PASSWORD) must be an integer, keeping the config value",
            "'db.ssl' (environment variable S_SSL) is a section and cannot be set by an environment variable, set its keys instead"
        ], $reader->getWarnings());
        self::assertSame([], $reader->getAppliedEnv());
    }

    public function testEnvNamesAreSafe() : void{
        $reader = ConfigReader::fromArray(["상점" => "a", "a" => ["b" => 1]])->withEnv("p", ["P_" => "x", "P___" => "y"]);
        self::assertSame([], $reader->getEnvNames("상점"));
        self::assertSame([], $reader->getEnvNames(""));
        self::assertSame("a", $reader->string("상점", ""));
        self::assertTrue($reader->has("a"));
        $this->expectException(\InvalidArgumentException::class);
        $reader->withSharedEnv("S");
    }

    public function testEnvPrefixMustBeAscii() : void{
        $this->expectException(\InvalidArgumentException::class);
        ConfigReader::fromArray([])->withEnv("상점");
    }

    public function testBoolAcceptsDigitsAndWarningsAreUnique() : void{
        $reader = ConfigReader::fromArray(["a" => false, "n" => 1])->withEnv("p", ["P_A" => "1", "P_N" => "x"]);
        self::assertTrue($reader->bool("a", false));
        self::assertSame(1, $reader->int("n", 1));
        self::assertSame(1, $reader->int("n", 1));
        self::assertCount(1, $reader->getWarnings());
    }
}
