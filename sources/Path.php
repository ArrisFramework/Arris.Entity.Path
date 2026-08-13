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
     * Нормализация набора атомов, как это делает обычная ОС:
     *  - '.' и пустые атомы нейтрализуются (выбрасываются);
     *  - '..' выталкивает предыдущий атом;
     *  - выше корня подняться нельзя: на пустом стеке '..'
     *    для абсолютного пути отбрасывается (корень '/'),
     *    для относительного — остаётся (ссылка на родителя).
     *
     * @param array $atoms
     * @param ?bool $isAbsolutePath
     *
     * @return array
     */
    private function normalizeAtoms(array $atoms, ?bool $isAbsolutePath = null): array
    {
        $isAbsolute = (bool)$isAbsolutePath;
        $stack = [];

        foreach ($atoms as $atom) {
            if ('..' === $atom) {
                $last = $stack[count($stack) - 1] ?? null;

                // пустой стек: не ниже корня
                if (null === $last) {
                    if ($isAbsolute) {
                        continue;
                    }

                    $stack[] = '..';
                    continue;
                }

                // ссылка на родителя за родителем: '../..'
                if ('..' === $last) {
                    $stack[] = '..';
                    continue;
                }

                array_pop($stack);
                continue;
            }

            if ('' === $atom || '.' === $atom) {
                continue;
            }

            $stack[] = $atom;
        }

        return $stack;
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
        $hasTS = ($hasTrailingSeparator ?? $this->hasTrailingSeparator) ? self::ATOM_SEPARATOR : '';
        $isAP = $this->isAbsolutePath ? self::ATOM_SEPARATOR : '';

        $atoms = $this->normalizeAtoms($this->atoms, $this->isAbsolutePath);

        $path
            = $isAP
            . implode(self::ATOM_SEPARATOR, $atoms)
            . (!empty($atoms) ? $hasTS : '');

        return preg_replace('#' . self::ATOM_SEPARATOR . '+#', self::ATOM_SEPARATOR, $path);
    }


    /**
     * Экспорт в строку. По умолчанию (null) вывод уважает внутренний флаг
     * hasTrailingSeparator; явный true/false принудительно добавляет/снимает
     * завершающий разделитель. Флаг инстанса не мутирует.
     *
     * @param bool|null $hasTrailingSeparator
     *
     * @return string
     */
    public function toString(?bool $hasTrailingSeparator = null): string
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
        $this->hasTrailingSeparator = $is_present;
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
        return new self($path, $isAbsolutePath, $hasTrailingSeparator);
    }

    /**
     * Фабричный метод-синоним create(): принимает строку, массив или инстанс Path.
     * Переданный Path стрингифицируется иммутабельно (с текущим трейлинг-сепаратором),
     * исходный инстанс не мутируется.
     *
     * @param Path|string|array $path
     * @param ?bool $isAbsolutePath
     * @param ?bool $hasTrailingSeparator
     *
     * @return Path
     */
    public static function from(
        Path|string|array $path,
        ?bool $isAbsolutePath = null,
        ?bool $hasTrailingSeparator = null
    ): Path
    {
        return new self($path, $isAbsolutePath, $hasTrailingSeparator);
    }

    /**
     * Path constructor
     *
     * Принимает путь как строку, массив сегментов или другой экземпляр Path.
     * Только файловые пути — работа с URL вынесена в отдельный класс.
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
            // иммутабельная стрингификация: экспорт перезапишет флаг тем же значением
            $path = $path->toString($path->hasTrailingSeparator);
        }

        if (is_string($path)) {
            // regex только когда есть что схлопывать
            if (str_contains($path, '//')) {
                $path = preg_replace('#/+#', '/', $path);
            }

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

            // автоопределение завершающего разделителя — только если флаг не задан явно
            if (is_null($hasTrailingSeparator)) {
                if ('' === $path[$numAtoms - 1]) {
                    $hasTrailingSeparator = (!$isAbsolutePath || $numAtoms > 1);
                    array_pop($path);
                } else {
                    $hasTrailingSeparator = false;
                }
            }
        }

        foreach ($path as $path_atom) {
            $_atom = $this->validateAtom($path_atom);

            if (!is_null($_atom)) {
                $atoms[] = $_atom;
            }
        }

        // нормализация на момент создания: '.' / '..' / пустые атомы
        $atoms = $this->normalizeAtoms($atoms, $isAbsolutePath);

        // на пустом пути завершающий разделитель не имеет смысла
        if ([] === $atoms) {
            $hasTrailingSeparator = false;
        }

        $this->atoms                = $atoms;
        $this->isAbsolutePath       = $isAbsolutePath;
        $this->hasTrailingSeparator = $hasTrailingSeparator;
    }

    /**
     * Приводит данные join-а к плоскому списку атомов.
     * Path стрингифицируется иммутабельно (с текущим трейлинг-сепаратором),
     * строка режется по разделителю, массив используется как есть.
     *
     * @param mixed $data
     *
     * @return array
     */
    private static function dataToAtoms(mixed $data): array
    {
        if ($data instanceof Path) {
            $data = $data->toString($data->hasTrailingSeparator);
        } elseif ($data instanceof PathInterface) {
            $data = (string)$data;
        }

        if (is_string($data)) {
            return explode(self::ATOM_SEPARATOR, trim($data, self::ATOM_SEPARATOR));
        }

        if (is_array($data)) {
            return $data;
        }

        return [$data];
    }

    /**
     * Присоединяет сегмент пути. По умолчанию трактуется как КАТАЛОГ:
     * результат получает hasTrailingSeparator = true (joinName() — имя файла).
     * Явный аргумент $trailingSeparator переопределяет поведение, например
     * join('html/index.php', trailingSeparator: false).
     *
     * @param mixed  $data
     * @param ?bool  $trailingSeparator
     *
     * @return Path
     */
    public function join(mixed $data, ?bool $trailingSeparator = null): Path
    {
        return new self(
            array_merge($this->atoms, self::dataToAtoms($data)),
            $this->isAbsolutePath,
            $trailingSeparator ?? true
        );
    }

    /**
     * @param mixed $data
     *
     * @return Path
     */
    public function joinName(mixed $data): Path
    {
        return new self(
            array_merge($this->atoms, self::dataToAtoms($data)),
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
        $path = $this->toString();

        return
            is_dir($path) ||
            (mkdir($path, $access_rights, true) && is_dir($path)
            );
    }


}

# -eof- #
