<?php

namespace Arris\Entity;

/**
 * Class Path
 *
 * Immutable
 *
 * @package Arris
 */
class Path implements PathInterface
{
    public array $atoms = [];

    public ?bool $hasTrailingSeparator;

    public ?bool $isAbsolutePath;

    /**
     * @param mixed $value
     *
     * @return mixed
     */
    private function validateAtom(mixed $value):mixed
    {
        if (is_string($value)) {
            if ($value === '') {
                return null;
            }

            if ($value === '.') {
                $value = '';
            }

            return $value;
        }

        if (is_array($value)) {
            return self::create($value)->toString();
        }

        if ($value instanceof PathInterface) {
            return $value->__toString();
        }

        return $value;
    }

    /**
     * Экспорт экземпляра Path в строку
     *
     * @param bool|null $hasTrailingSeparator
     *
     * @return string
     */
    private function export(?bool $hasTrailingSeparator = null): string
    {
        // если переданный аргумент НЕ null - он перекрывает предыдущие настройки
        if (!is_null($hasTrailingSeparator)) {
            $this->hasTrailingSeparator = $hasTrailingSeparator;
        }

        $hasTS = $this->hasTrailingSeparator ? DIRECTORY_SEPARATOR : '';
        $isAP = $this->isAbsolutePath ? DIRECTORY_SEPARATOR : '';

        $path
            = $isAP
            . implode(self::ATOM_SEPARATOR, $this->atoms)
            . $hasTS;

        if (str_contains($path, ':||')) {
            $path = preg_replace('#:\|\|#', '://', $path);
        } else {
            $path = preg_replace('#' . self::ATOM_SEPARATOR . '+#', self::ATOM_SEPARATOR, $path);
        }

        return $path;
    }


    /**
     * @param bool $hasTrailingSeparator
     *
     * @return string
     */
    public function toString(bool $hasTrailingSeparator = false): string
    {
        return $this->export($hasTrailingSeparator);
    }

    /**
     * @return string
     */
    public function __toString(): string
    {
        return $this->toString();
    }

    /**
     * Мутирует текущий инстанс - устанавливает флаг "завершающий слэш"
     *
     * @param bool $is_present
     *
     * @return $this
     */
    public function setTrailingSeparator(bool $is_present = true):Path
    {
        $this->hasTrailingSeparator = (bool)$is_present;
        return $this;
    }

    /**
     * Мутирует текущий инстанс - устанавливает флаг "абсолютный путь (начинается с /)"
     *
     * @param bool $is_present
     * @return Path
     */
    public function setAbsolutePath(bool $is_present = true): Path
    {
        $this->isAbsolutePath = $is_present;
        return $this;
    }

    /**
     * Мутирует инстанс - устанавливает опции
     *
     * @param array $options
     *
     * @return Path
     */
    public function setOptions(array $options = []): Path
    {
        if (isset($options['isAbsolute'])) {
            $this->isAbsolutePath = (bool)$options['isAbsolute'];
        }

        if (isset($options['hasTrailingSeparator'])) {
            $this->hasTrailingSeparator = (bool)$options['hasTrailingSeparator'];
        }

        return $this;
    }

    /**
     * Create immutable instance
     *
     * @param Path|string|array $path
     *
     * @param ?bool $isAbsolutePath
     * @param ?bool $hasTrailingSeparator
     * @return Path
     */
    public static function create(
        Path|string|array $path,
        ?bool $isAbsolutePath = null,
        ?bool $hasTrailingSeparator = null
    ): Path
    {
        if ($path instanceof Path) {
            $path = $path->toString(true);
        }

        return new self($path, $isAbsolutePath, $hasTrailingSeparator);
    }

    /**
     * Path constructor
     *
     * Что делать с попыткой склейки URL-схемы через Path?
     * a) правильный путь: сделать свой класс для склейки URL-ов
     * б) костыль: если есть схема - менять :// на :|| (в имени нормального файла такого не бывает), а при выводе строки менять обратно.
     *    Используем костыль
     *
     * @param $path - строка | массив строк | массив элементов (строка / экземпляр PathInterface)
     */
    public function __construct(
        Path|string|array $path,
        ?bool $isAbsolutePath = null,
        ?bool $hasTrailingSeparator = null
    )
    {
        $atoms = [];

        if ($path instanceof Path) {
            $path = $path->toString();
        }

        if (is_string($path)) {
            if (str_contains($path, '://')) {
                $path = str_replace('://', ':||', $path);
            }

            $path = preg_replace('#/+#', '/', $path);

            if ('' === $path) {
                $isAbsolutePath = true;
            }

            $path = explode(self::ATOM_SEPARATOR, $path);
        }

        $numAtoms = count($path);

        if ($numAtoms > 1) {
            if ('' === $path[0] ) {
                $isAbsolutePath = true;
                array_shift($path);
                --$numAtoms;
            }

            if ('' === $path[$numAtoms - 1]) {
                $hasTrailingSeparator = (!$isAbsolutePath || $numAtoms > 1);
                array_pop($path);
            } else {
                $hasTrailingSeparator = false;
            }
        }


        foreach ($path as $path_atom) {
            $_atom = $this->validateAtom($path_atom);

            if (!is_null($_atom)) {
                $atoms[] = $_atom;
            }
        }

        $this->atoms                = $atoms;
        $this->isAbsolutePath       = $isAbsolutePath;
        $this->hasTrailingSeparator = $hasTrailingSeparator;
    }

    public function join(mixed $data): Path
    {
        if (is_string($data)) {
            $data = explode(DIRECTORY_SEPARATOR, $data);
        }

        return new self(
            array_merge($this->atoms, [$data]),
            $this->isAbsolutePath,
            $this->hasTrailingSeparator
        );
    }

    /**
     * @param mixed $data
     *
     * @return Path
     */
    public function joinName(mixed $data): Path
    {
        if (is_string($data)) {
            $data = explode(DIRECTORY_SEPARATOR, $data);
        }

        return new self(
            array_merge($this->atoms, [$data]),
            $this->isAbsolutePath,
            false
        );
    }

    /**
     * @return bool
     */
    public function isDirectory(): bool
    {
        return is_dir($this->toString());
    }

    /**
     * Проверяет наличие файла
     *
     * @return bool
     */
    public function isFile():bool
    {
        $fn = $this->toString();
        return is_file($fn) && is_readable($fn);
    }

    /**
     *
     * @param int $access_rights
     * @return bool
     */
    public function makePath(int $access_rights = 0777):bool
    {
        $path = $this->toString(); // не нужно?

        return
            is_dir($path) ||
            (mkdir($path, $access_rights, true) && is_dir($path)
            );
    }


}

# -eof- #
