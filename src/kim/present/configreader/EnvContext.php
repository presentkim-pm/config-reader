<?php

/**
 *
 *  ____                           _   _  ___
 * |  _ \ _ __ ___  ___  ___ _ __ | |_| |/ (_)_ __ ___
 * | |_) | '__/ _ \/ __|/ _ \ '_ \| __| ' /| | '_ ` _ \
 * |  __/| | |  __/\__ \  __/ | | | |_| . \| | | | | | |
 * |_|   |_|  \___||___/\___|_| |_|\__|_|\_\_|_| |_| |_|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the MIT License. see <https://opensource.org/licenses/MIT>.
 *
 * @author       PresentKim (debe3721@gmail.com)
 * @link         https://github.com/PresentKim
 * @license      https://opensource.org/licenses/MIT MIT License
 *
 *   (\ /)
 *  ( . .) ♥
 *  c(")(")
 *
 * @noinspection PhpUnused
 */


declare(strict_types=1);

namespace kim\present\configreader;

/**
 * The environment variables a {@see ConfigReader} reads: the prefix of the plugin, the shared prefix, and the
 * state shared by the readers of one config (the files read and the variables applied).
 *
 * @internal
 */
final class EnvContext{

    /** The largest file a "_FILE" variable may name, so a wrong path cannot exhaust the memory. */
    public const int MAX_FILE_SIZE = 1024 * 1024;

    /**
     * @param array<string, string>|null      $env     the variables, null to read them with getenv()
     * @param \ArrayObject<string, string>    $files   the contents of the "_FILE" variables read so far
     * @param \ArrayObject<string, string>    $applied the variables applied so far, by the full key they set
     */
    private function __construct(
        public readonly ?string $prefix,
        public readonly ?string $sharedPrefix,
        public readonly string $sharedRoot,
        private readonly ?array $env,
        private readonly \ArrayObject $files,
        private readonly \ArrayObject $applied
    ){}

    /** @param array<string, string>|null $env */
    public static function create(?array $env) : self{
        return new self(null, null, "", $env, new \ArrayObject(), new \ArrayObject());
    }

    /** @param array<string, string>|null $env null to keep the variables of this context */
    public function withPrefix(string $prefix, ?array $env) : self{
        return new self($prefix, $this->sharedPrefix, $this->sharedRoot, $env ?? $this->env, $this->files, $this->applied);
    }

    /** @param array<string, string>|null $env null to keep the variables of this context */
    public function withShared(string $prefix, string $root, ?array $env) : self{
        return new self($this->prefix, $prefix, $root, $env ?? $this->env, $this->files, $this->applied);
    }

    /** Records that the given variable set the given full key. */
    public function apply(string $fullKey, string $name) : void{
        $this->applied->offsetSet($fullKey, $name);
    }

    /** Forgets that a variable set the given full key, when its value is not used. */
    public function unapply(string $fullKey) : void{
        $this->applied->offsetUnset($fullKey);
    }

    /** Returns the name of the variable that set the given full key, null if none. */
    public function getApplied(string $fullKey) : ?string{
        return $this->applied->offsetExists($fullKey) ? $this->applied->offsetGet($fullKey) : null;
    }

    /**
     * Returns the variables applied so far, by the full key they set.
     *
     * @return array<string, string>
     */
    public function getAllApplied() : array{
        return $this->applied->getArrayCopy();
    }

    public function clearApplied() : void{
        $this->applied->exchangeArray([]);
    }

    /** Returns the value of the given variable, null if it is not set. */
    public function read(string $name) : ?string{
        if($this->env !== null){
            return $this->env[$name] ?? null;
        }
        $value = getenv($name);
        return is_string($value) ? $value : null;
    }

    /**
     * Returns all the variables.
     *
     * @return array<string, string>
     */
    public function all() : array{
        return $this->env ?? getenv();
    }

    /**
     * Reads the file named by a "_FILE" variable without its trailing line break, once per config.
     *
     * @throws \RuntimeException if the file cannot be read, so a missing secret stops the plugin instead of
     *                           silently falling back to another value
     */
    public function readFile(string $name, string $path) : string{
        if(isset($this->files[$name])){
            return $this->files[$name];
        }
        if(!is_file($path) || !is_readable($path)){
            throw new \RuntimeException("Environment variable $name names a file that cannot be read ($path)");
        }
        $size = filesize($path);
        if($size === false || $size > self::MAX_FILE_SIZE){
            throw new \RuntimeException("Environment variable $name names a file larger than " . self::MAX_FILE_SIZE . " bytes ($path)");
        }
        $content = file_get_contents($path);
        if($content === false){
            throw new \RuntimeException("Environment variable $name names a file that cannot be read ($path)");
        }
        return $this->files[$name] = rtrim($content, "\r\n");
    }
}
