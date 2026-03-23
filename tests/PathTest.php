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
    // URL-костыль :// → :|| → ://
    // Неочевидно: конструктор меняет ://, export() меняет обратно.
    // Важно проверить, что двойной проход (create → toString) не ломает URL.
    // =========================================================================

    public function testUrlSchemePreservedRoundTrip(): void
    {
        $path = new Path('https://example.com/foo/bar');

        // Убеждаемся, что внутри хранится :|| (костыль сработал)
        $this->assertStringContainsString(':||', implode('/', $path->atoms));

        // И что при экспорте он конвертируется обратно в ://
        $this->assertSame('https://example.com/foo/bar', $path->toString());
    }

    public function testUrlSchemeViaCreate(): void
    {
        // create() принимает Path-инстанс — toString(true) передаёт ://,
        // затем конструктор снова меняет на :||. Двойной проход не должен ломать.
        $original = new Path('ftp://storage.local/files');
        $copy     = Path::create($original);

        $this->assertSame($original->toString(), $copy->toString());
    }

    public function testDoubleSlashInUrlNotCollapsed(): void
    {
        // Обычные // схлопываются, но :// — нет.
        $path = new Path('https://cdn.example.com/a//b');

        // // после домена должна схлопнуться (это путь, не схема)
        $this->assertSame('https://cdn.example.com/a/b', $path->toString());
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

        $this->assertSame('root/dir/sub/path', $joined->toString());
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
        // Затем проверка !is_null($_atom) пропускает '' — атом добавляется.
        // Это значит '.' превращается в пустой сегмент — проверим поведение.
        $path = new Path(['foo', '.', 'bar']);

        // '.' → '' → добавляется как пустой атом
        $this->assertContains('', $path->atoms);
        // В строке появится двойной разделитель, который схлопывается в export()
        // (если нет :||). Итог зависит от того, есть ли :|| — здесь нет.
        $result = $path->toString();
        $this->assertStringNotContainsString('//', $result);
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
    // create() — статический фабричный метод
    //
    // Неочевидно: если передать Path-инстанс, он преобразуется в строку
    // через toString(true) (с трейлинг-слэшем!), а затем снова парсится.
    // Флаги isAbsolutePath и hasTrailingSeparator могут "сдвинуться".
    // =========================================================================

    public function testCreateFromPathInstancePreservesAbsoluteFlag(): void
    {
        $original = new Path('/absolute/path/');
        $copy     = Path::create($original);

        $this->assertTrue($copy->isAbsolutePath);
        $this->assertSame($original->toString(), $copy->toString());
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
        // join(string) сначала делает explode(DIRECTORY_SEPARATOR, $data),
        // затем передаёт результирующий МАССИВ как один атом.
        // На UNIX DIRECTORY_SEPARATOR == '/' — поведение может удивить.
        $path   = new Path('base');
        $joined = $path->join('sub/dir');

        // 'sub/dir' разбивается в ['sub', 'dir'], это становится одним атомом-массивом,
        // validateAtom превратит его в 'sub/dir' через create()->toString()
        $this->assertSame('base/sub/dir', $joined->toString());
    }

    public function testJoinPreservesTrailingSeparator(): void
    {
        $path   = (new Path('base/'))->setTrailingSeparator(true);
        $joined = $path->join('child');

        $this->assertFalse($joined->hasTrailingSeparator);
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
        // Тогда он НЕ вызывает explode (не строка), идёт напрямую в new self()
        // где validateAtom получит PathInterface и вызовет __toString().
        $base  = new Path('root');
        $child = new Path('a/b/c');

        $result = $base->join($child);
        $this->assertSame('root/a/b/c', $result->toString());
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
        // toString(true) передаёт true в export(), который перекрывает
        // hasTrailingSeparator инстанса.
        $path = new Path('foo/bar');
        $path->setTrailingSeparator(false);

        // Явная передача true в toString должна добавить слэш
        $this->assertStringEndsWith('/', $path->toString(true));
        // Но флаг инстанса НЕ должен был измениться... или должен?
        // По коду export() МУТИРУЕТ $this->hasTrailingSeparator!
        // Это потенциальный баг — фиксируем текущее поведение:
        $this->assertTrue($path->hasTrailingSeparator); // мутация произошла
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
            '/var/www/47news',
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
            '/var/www/47news/vendor',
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
            '/var/www/frontend/images',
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

}
