<?php

namespace Arris\Entity;

interface PathInterface
{
    /**
     * The character used to separate path atoms.
     */
    public const ATOM_SEPARATOR = '/';

    /**
     * The character used to separate path name atoms.
     */
    public const EXTENSION_SEPARATOR = '.';

    /**
     * The atom used to represent 'parent'.
     */
    const PARENT_ATOM = '..';

    /**
     * The atom used to represent 'self'.
     */
    public const SELF_ATOM = '.';

    public function __construct(Path|string|array $path,
                                ?bool $isAbsolutePath = null,
                                ?bool $hasTrailingSeparator = null);

    public function validateAtom($value);

    public function toString(bool $hasTrailingSeparator = false);
    public function __toString();

    public function setAbsolutePath(bool $is_present = true);
    public function setTrailingSeparator(bool $is_present = true);
    public function setOptions(array $options = []);

    public static function create(Path|string|array $path,
                                  ?bool $isAbsolutePath = null,
                                  ?bool $hasTrailingSeparator = null);
    public function join($data);
    public function joinName($data);

    public function isPresent():bool;
    public function makePath(int $access_rights = 0777):bool;

    public function isFile():bool;
}

# -eof- #