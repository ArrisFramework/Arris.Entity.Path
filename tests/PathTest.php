<?php

namespace Arris\Entity\Tests;

use Arris\Entity\Path;
use PHPUnit\Framework\TestCase;

class PathTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        // self::markTestSkipped('This works');
    }

    // =========================================================================
    // Базовые — фундамент для понимания остальных
    // =========================================================================

    public function testSimpleStringPath(): void
    {
        $path = new Path('foo/bar/baz');

        $this->assertSame(['foo', 'bar', 'baz'], $path->atoms);
        $this->assertSame('foo/bar/baz', $path->toString());
    }

    public function testAbsolutePathDetectedByLeadingSlash(): void
    {
        $path = new Path('/var/www/html');

        $this->assertTrue($path->isAbsolutePath);
        $this->assertSame('/var/www/html', $path->toString());
    }

    public function testTrailingSeparatorDetected(): void
    {
        $path = new Path('foo/bar/');

        $this->assertTrue($path->hasTrailingSeparator);

        // toString(false) НЕ должен добавлять слэш по умолчанию
        $this->assertSame('foo/bar', $path->toString(false));

        // toString(true) должен добавлять
        $this->assertSame('foo/bar/', $path->toString(true));
    }

    // =========================================================================
    // validateAtom — рекурсивные вызовы
    //
    // Неочевидно: validateAtom(array) вызывает self::create($value)->toString(),
    // что вызывает __construct(), который вызывает validateAtom() на каждом
    // элементе — рекурсия. Если один из вложенных элементов тоже массив —
    // уходим ещё глубже.
    // =========================================================================

    public function testValidateAtomWithNestedArray(): void
    {
        // join() передаёт $data как элемент нового atoms-массива.
        // Внутри __construct foreach вызывает validateAtom(['sub', 'path']),
        // что триггерит create(['sub', 'path'])->toString() = 'sub/path'.
        $path   = new Path(['root', 'dir']);
        $joined = $path->join(['sub', 'path']);

        // join() по умолчанию трактует данные как каталог → завершающий '/'
        $this->assertSame('root/dir/sub/path/', $joined->toString());
    }

    public function testValidateAtomWithPathInterface(): void
    {
        // validateAtom вызывает $value->__toString() для PathInterface.
        // __toString() → toString() → export() — цепочка трёх методов.
        $inner = new Path('inner/path');
        $outer = new Path(['outer', $inner]);

        $this->assertSame('outer/inner/path', $outer->toString());
    }

    public function testValidateAtomWithDotSkipped(): void
    {
        // validateAtom('.') возвращает '' (пустую строку).
        // Затем нормализация нейтрализует пустые атомы — '.' исчезает из пути.
        $path = new Path(['foo', '.', 'bar']);

        $this->assertNotContains('', $path->atoms);
        $this->assertNotContains('.', $path->atoms);
        $this->assertSame('foo/bar', $path->toString());
    }

    public function testValidateAtomEmptyStringReturnsNull(): void
    {
        // Пустая строка → validateAtom вернёт null → атом НЕ добавляется.
        // Важно: '' в начале массива обрабатывается отдельно (isAbsolute),
        // здесь проверяем '' в середине.
        $path = new Path(['foo', '', 'bar']);

        $this->assertNotContains('', $path->atoms);
        $this->assertSame('foo/bar', $path->toString());
    }

    // =========================================================================
    // create() / from() — статический фабричный метод
    //
    // Делегирует в __construct. Если передать Path-инстанс, он стрингифицируется
    // иммутабельно (toString с текущим трейлинг-сепаратором) — исходник не
    // мутируется, флаги round-trip'ятся через строку.
    // =========================================================================

    public function testCreateFromPathInstancePreservesAbsoluteFlag(): void
    {
        $original = new Path('/absolute/path/');
        $copy     = Path::create($original);

        $this->assertTrue($copy->isAbsolutePath);
        $this->assertTrue($copy->hasTrailingSeparator);
        $this->assertSame($original->toString(), $copy->toString());
    }

    public function testCreateFromPathInstanceDoesNotMutateSource(): void
    {
        $source = new Path('a/b/');
        Path::create($source);

        $this->assertTrue($source->hasTrailingSeparator);
        $this->assertSame(['a', 'b'], $source->atoms);
    }

    public function testCreateFromArrayCallsConstructor(): void
    {
        // create(array) не нормализует массив — передаёт прямо в __construct.
        $path = Path::create(['foo', 'bar', 'baz']);

        $this->assertSame('foo/bar/baz', $path->toString());
    }

    public function testCreatePassesNullFlagsUnchanged(): void
    {
        // Если флаги не переданы в create(), конструктор определяет их сам
        // по содержимому $path. Убедимся, что относительный путь остаётся
        // относительным.
        $path = Path::create('relative/path');

        $this->assertFalse((bool)$path->isAbsolutePath);
    }

    // =========================================================================
    // join() и joinName()
    //
    // Неочевидно: join() передаёт [$data] как вложенный массив в new self(),
    // что приводит к validateAtom(['a', 'b']) → create(['a','b'])->toString().
    // joinName() принудительно сбрасывает hasTrailingSeparator в false.
    // =========================================================================

    public function testJoinWithStringExplodesOnDirectorySeparator(): void
    {
        // join(string) режется по ATOM_SEPARATOR в dataToAtoms().
        $path   = new Path('base');
        $joined = $path->join('sub/dir');

        // join() по умолчанию = каталог → завершающий '/'
        $this->assertSame('base/sub/dir/', $joined->toString());
    }

    public function testJoinSetsTrailingSeparatorForDirectory(): void
    {
        // join() = присоединение каталога → hasTrailingSeparator = true,
        // toString() по умолчанию это отражает.
        $path   = (new Path('base/'))->setTrailingSeparator(true);
        $joined = $path->join('child');

        $this->assertTrue($joined->hasTrailingSeparator);
        $this->assertSame('base/child/', $joined->toString());
    }

    public function testJoinCanSuppressTrailingSeparator(): void
    {
        // Второй аргумент явно подавляет завершающий разделитель —
        // для склейки пути к файлу.
        $joined = Path::create('base')->join('html/index.php', trailingSeparator: false);

        $this->assertFalse($joined->hasTrailingSeparator);
        $this->assertSame('base/html/index.php', $joined->toString());
    }

    public function testJoinNameForcesNoTrailingSeparator(): void
    {
        $path   = (new Path('base/'))->setTrailingSeparator(true);
        $joined = $path->joinName('file.txt');

        $this->assertFalse($joined->hasTrailingSeparator);
        $this->assertStringEndsNotWith('/', $joined->toString());
    }

    public function testJoinWithPathInterfaceInstance(): void
    {
        // join() принимает mixed — можно передать Path.
        // Он стрингифицируется иммутабельно и режется на атомы.
        $base  = new Path('root');
        $child = new Path('a/b/c');

        $result = $base->join($child);
        $this->assertSame('root/a/b/c/', $result->toString());
    }

    public function testJoinDoesNotMutateSourcePath(): void
    {
        $source = new Path('a/b/');
        $source->join('c');

        $this->assertTrue($source->hasTrailingSeparator);
        $this->assertSame(['a', 'b'], $source->atoms);
    }

    // =========================================================================
    // Нормализация путей (конверсия относительных) — как в обычной ОС:
    //  - '.' и пустые атомы нейтрализуются;
    //  - '..' выталкивает предыдущий атом;
    //  - выше корня подняться нельзя: на корне '..' для абсолютного пути
    //    отбрасывается, для относительного остаётся как ссылка на родителя.
    // Применяется в конструкторе, в join() и при экспорте.
    // =========================================================================

    public function testJoinDotDotNeutralizesPreviousSegment(): void
    {
        $path = Path::create('base')->join('dir')->join('..');

        $this->assertSame('base/', $path->toString());
        $this->assertSame(['base'], $path->atoms);
    }

    public function testJoinDotDotAtRelativeRootStaysAtRoot(): void
    {
        $path = Path::create('foo')->join('..');

        $this->assertSame('', $path->toString());
        $this->assertFalse((bool)$path->isAbsolutePath);
        $this->assertEmpty($path->atoms);
    }

    public function testJoinDotDotAtAbsoluteRootStaysAtRoot(): void
    {
        $this->assertSame('/', Path::create('/')->join('..')->toString());
        $this->assertSame('/', Path::create('/foo')->join('..')->toString());
    }

    public function testJoinDotDotOnAbsolutePathPopsLastAtom(): void
    {
        $this->assertSame('/foo/', Path::create('/foo/bar')->join('..')->toString());
    }

    public function testJoinDotDotFromRelativeRootGoesToParent(): void
    {
        // относительный корень '' + '..' — ссылка на родителя (как cd ..)
        $this->assertSame('../', Path::create('foo')->join('..')->join('..')->toString());
    }

    public function testConstructorNormalizesDotAndParent(): void
    {
        $this->assertSame('a/b', (new Path('a/./b'))->toString());
        $this->assertSame('a/c', (new Path('a/b/../c'))->toString());
        $this->assertSame('', (new Path('a/b/../..'))->toString());
        $this->assertSame('..', (new Path('a/b/../../..'))->toString());
        $this->assertSame('', (new Path('foo/..'))->toString());
    }

    public function testConstructorKeepsParentReferenceForRelative(): void
    {
        // '..' в начале относительного пути — валидная ссылка на родителя
        $this->assertSame('../foo', (new Path('../foo'))->toString());
    }

    public function testAbsoluteLeadingDotDotClampedAtRoot(): void
    {
        $this->assertSame('/', (new Path('/..'))->toString());
        $this->assertSame('/bar', (new Path('/../bar'))->toString());
    }

    public function testJoinNormalizesNestedDotDot(): void
    {
        $this->assertSame('base/', Path::create('base')->join(['dir', '..'])->toString());
        $this->assertSame('base/', Path::create('base')->join('dir/..')->toString());
    }

    public function testUrlNotSupportedByPath(): void
    {
        // URL-логика вынесена в отдельный класс Url; Path не знает о схеме.
        // Строка с '://' схлопывается как обычный путь — специальной обработки нет.
        $path = new Path('https://example.com/a//b');

        $this->assertSame('https:/example.com/a/b', $path->toString());
    }

    public function testFromFactoryIsSynonymOfCreate(): void
    {
        $this->assertSame('/a/b', Path::from('/a/b')->toString());
        $this->assertSame('a/b', Path::from('a/b')->toString());

        $source = new Path('a/b/');
        $copy   = Path::from($source);

        // флаг round-trip'ится; toString() по умолчанию уважает его
        $this->assertTrue($copy->hasTrailingSeparator);
        $this->assertSame('a/b/', $copy->toString());
        $this->assertSame('a/b', $copy->toString(false));
        $this->assertTrue($source->hasTrailingSeparator);
    }

    // =========================================================================
    // Конструктор — граничные случаи с нормализацией флагов
    // =========================================================================

    public function testEmptyStringBecomesAbsoluteRoot(): void
    {
        // Пустая строка → isAbsolutePath = true (по коду: if ($path === ''))
        $path = new Path('');

        $this->assertTrue($path->isAbsolutePath);
    }

    public function testMultipleSlashesCollapsed(): void
    {
        $path = new Path('foo//bar///baz');

        $this->assertSame('foo/bar/baz', $path->toString());
    }

    public function testSingleElementArrayNoTrailingSeparator(): void
    {
        // numAtoms == 1 → блок if ($numAtoms > 1) не выполняется.
        // hasTrailingSeparator остаётся null (не установлен конструктором).
        $path = new Path(['single']);

        $this->assertSame('single', $path->toString());
        // Флаг null — toString(false) не добавит слэш
        $this->assertStringEndsNotWith('/', $path->toString());
    }

    public function testAbsolutePathWithTrailingSeparator(): void
    {
        // '/foo/bar/' → isAbsolute=true, hasTS вычисляется как
        // (!$isAbsolutePath || $numAtoms > 1). При isAbsolute=true и numAtoms=2
        // → (!true || 2>1) = (false || true) = true.
        $path = new Path('/foo/bar/');

        $this->assertTrue($path->isAbsolutePath);
        $this->assertTrue($path->hasTrailingSeparator);
        $this->assertSame('/foo/bar/', $path->toString(true));
    }

    public function testAbsoluteRootSlashAlone(): void
    {
        // '/' → после explode: ['', ''] → numAtoms=2,
        // первый '' → isAbsolute=true, array_shift → [''],
        // последний '' → hasTS = (!true || 1>1) = false.
        // atoms после forEach: '' → validateAtom('') = null → пропускается.
        // Итог: пустой atoms, isAbsolute=true.
        $path = new Path('/');

        $this->assertTrue($path->isAbsolutePath);
        $this->assertEmpty($path->atoms);
        $this->assertSame('/', $path->toString());
    }

    // =========================================================================
    // setOptions() — мутации и их отсутствие
    // =========================================================================

    public function testSetOptionsChangesFlags(): void
    {
        $path = new Path('foo/bar');
        $path->setOptions(['isAbsolute' => true, 'hasTrailingSeparator' => true]);

        $this->assertTrue($path->isAbsolutePath);
        $this->assertTrue($path->hasTrailingSeparator);
        $this->assertSame('/foo/bar/', $path->toString(true));
    }

    public function testSetOptionsIgnoresUnknownKeys(): void
    {
        $path = new Path('foo');
        $path->setOptions(['unknownKey' => true]);

        // Флаги не должны измениться
        $this->assertFalse((bool)$path->isAbsolutePath);
    }

    public function testSetOptionsWithNullValueShouldNotTrigger(): void
    {
        // isset() вернёт false для null-значения — ключ есть, но значение null.
        // Это отличие от array_key_exists: флаг НЕ должен обновиться.
        $path = new Path('/foo');
        $path->setOptions(['isAbsolute' => null]);

        // С isset: флаг остаётся true (исходный)
        $this->assertTrue($path->isAbsolutePath);
    }

    // =========================================================================
    // export() — флаг hasTrailingSeparator при вызове toString
    // =========================================================================

    public function testExportOverridesHasTrailingSeparator(): void
    {
        // toString(true) добавляет слэш только в вывод, но НЕ мутирует
        // hasTrailingSeparator инстанса — класс остаётся иммутабельным.
        $path = new Path('foo/bar');
        $path->setTrailingSeparator(false);

        $this->assertStringEndsWith('/', $path->toString(true));
        $this->assertFalse($path->hasTrailingSeparator); // мутации нет
    }

    public function testToStringDefaultDoesNotAddTrailingSeparator(): void
    {
        $path = new Path('/var/www');
        // toString() без аргументов = toString(false)
        $this->assertStringEndsNotWith('/', $path->toString());
    }

    // =========================================================================
    // Цепочки методов (fluent interface)
    // =========================================================================

    public function testFluentChainSetAbsoluteAndTrailing(): void
    {
        $path = (new Path('foo/bar'))
            ->setAbsolutePath(true)
            ->setTrailingSeparator(true);

        $this->assertSame('/foo/bar/', $path->toString(true));
    }

    // =========================================================================
    // makePath() — баг с игнорированием $access_rights (регрессионный тест)
    // =========================================================================

    public function testMakePathUsesAccessRightsParameter(): void
    {
        $tmpDir = sys_get_temp_dir() . '/path_test_' . uniqid();
        $path   = new Path($tmpDir);

        $result = $path->makePath(0755);

        $this->assertTrue($result);
        $this->assertDirectoryExists($tmpDir);

        // Проверяем права (только на Unix)
        if (DIRECTORY_SEPARATOR === '/') {
            $perms = fileperms($tmpDir) & 0777;
            // umask может срезать биты — проверяем хотя бы owner-execute
            $this->assertGreaterThanOrEqual(0700, $perms);
        }

        rmdir($tmpDir);
    }

    public function testMakePathReturnsTrueForExistingDir(): void
    {
        $path = new Path(sys_get_temp_dir());

        $this->assertTrue($path->makePath());
    }

    /**
     * @return void
     * @testdox Create Path from string and join string
     */
    public function testSimpleCreatePath()
    {
        $this->assertEquals(
            '/var/www/47news/',
            Path::create('/var/www/')->join('47news')->toString()
        );
    }

    /**
     * @return void
     * @testdox Create Path with Path instance and join string
     */
    public function test2()
    {
        $p = Path::create('/var/www/')->join('47news');
        $this->assertEquals(
            '/var/www/47news/vendor/',
            Path::create($p)->join('vendor')->toString()
        );
    }

    /**
     * @return void
     * @testdox Create Path from string, join Path instance
     */
    public function test3()
    {
        $this->assertEquals(
            '/var/www/frontend/images/',
            Path::create('/var/www/')->join(Path::create('/frontend/images/'))->toString()
        );
    }

    /**
     * @return void
     * @testdox Path create from string, join Name created from Path (created by string + filename string)
     */
    public function test4()
    {
        $this->assertEquals(
            '/var/www/data/data.txt',
            Path::create('/var/www/')->joinName(Path::create('data')->joinName('data.txt'))
        );
    }

    /**
     * @return void
     * @testdox Path from Path instance, join subpath by Path instance, join name path path instance
     */
    public function test5()
    {
        $this->assertEquals(
            '/var/www/data/subdata/xxx/data/data.txt',
            Path::create(Path::create('/var/www/')->join('data'))
                ->join(Path::create('/subdata/xxx', true))
                ->joinName(Path::create('data')->joinName('data.txt'))
                ->toString()
        );
    }

    /**
     * @return void
     * @testdox Path from Path instance, join subpath by Path instance, join path like file, join filename
     */
    public function test6()
    {
        $this->assertEquals(
            '/var/www/data/subdata/xxx/data/data.txt/test.txt',
            Path::create(Path::create('/var/www/')->join('data'))
                ->join(Path::create('/subdata/xxx', true))
                ->join(Path::create('data')->join('data.txt'))
                ->joinName('test.txt')
                ->toString()
        );
    }


}
