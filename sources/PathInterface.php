<?php

namespace Arris\Entity;

interface PathInterface
{
    /**
     * The character used to separate path atoms.
     */
    public const ATOM_SEPARATOR = '/';

    public function __construct(Path|string|array $path,
                                ?bool $isAbsolutePath = null,
                                ?bool $hasTrailingSeparator = null);

    public function toString(?bool $hasTrailingSeparator = null): string;
    public function __toString();

    public function setAbsolutePath(bool $is_present = true);
    public function setTrailingSeparator(bool $is_present = true);
    public function setOptions(array $options = []);

    public static function create(Path|string|array $path,
                                  ?bool $isAbsolutePath = null,
                                  ?bool $hasTrailingSeparator = null);
    public static function from(Path|string|array $path,
                                ?bool $isAbsolutePath = null,
                                ?bool $hasTrailingSeparator = null);
    public function join($data, ?bool $trailingSeparator = null);
    public function joinName($data);

    public function isDirectory():bool;
    public function makePath(int $access_rights = 0777):bool;

    public function isFile():bool;
}

# -eof- #