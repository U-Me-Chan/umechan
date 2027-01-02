<?php

/**
 * Проверка порядка методов внутри классов (и enum):
 *
 *   1. все публичные статические методы
 *   2. все публичные (нестатические) методы
 *   3. все защищённые (protected) методы
 *
 * Приватные методы допустимы после остальных (в конце класса).
 * Методы с нестандартными модификаторами (protected/private static)
 * в проверке не участвуют. Замыкания и анонимные классы игнорируются.
 *
 * Запуск:  php tools/check-method-order.php [путь ...]
 * Без путей проверяется директория src/.
 *
 * Код возврата: 0 — всё в порядке, 1 — найдены нарушения, 2 — ошибка пути.
 */

/**
 * Проверяет один PHP-файл.
 *
 * @param string $file путь к PHP-файлу
 * @return int количество нарушений
 */
function check_file(string $file): int
{
    $tokens = token_get_all(file_get_contents($file));
    $count = count($tokens);

    $depth = 0;             // текущая глубина фигурных скобок
    $frame = null;          // кадр открытого класса: ['start' => int, 'ranks' => [...]]
    $class_pending = false; // после T_CLASS/T_ENUM ждём открывающую скобку
    $modifiers = [];        // модификаторы, набранные перед T_FUNCTION
    $errors = 0;

    for ($i = 0; $i < $count; $i++) {
        $token = $tokens[$i];

        if (is_string($token)) {
            if ($token === '{') {
                $depth++;
                if ($class_pending) {
                    $frame = ['start' => $depth, 'ranks' => []];
                    $class_pending = false;
                    $modifiers = [];
                }
            } elseif ($token === '}') {
                $depth--;
                if ($frame !== null && $depth < $frame['start']) {
                    // Закрывается тело класса — проверяем порядок
                    $errors += validate_frame($file, $frame);
                    $frame = null;
                }
                $modifiers = [];
            }
            continue;
        }

        $id = $token[0];
        $line = $token[2];

        if ($id === T_CLASS || $id === T_ENUM) {
            $class_pending = true;
            continue;
        }

        if ($id === T_FUNCTION) {
            // Замыкания и анонимные функции (function () {...}) пропускаем:
            // за T_FUNCTION сразу идёт скобка параметров
            $next = next_significant($tokens, $i);
            if ($next === '(') {
                continue;
            }

            $rank = classify($modifiers);
            // Нестандартные модификаторы (protected/private static) пропускаем
            if ($rank !== null && $frame !== null) {
                $frame['ranks'][] = [$rank, $line];
            }
            $modifiers = [];
            continue;
        }

        if (in_array($id, [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC], true)) {
            $modifiers[] = $token[1]; // имя модификатора как строка
            continue;
        }

        // Любой значимый токен (кроме пробелов и комментариев)
        // сбрасывает накопленные модификаторы
        if (!in_array($id, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            $modifiers = [];
        }
    }

    return $errors;
}

/**
 * Возвращает следующий значимый токен (не пробел и не комментарий),
 * начиная с $from. Строковые токены возвращаются как есть.
 *
 * @param array<int, array{0: int, 1: string, 2: int}|string> $tokens
 * @param int $from
 * @return string|int|null
 */
function next_significant(array $tokens, int $from): mixed
{
    for ($i = $from + 1; $i < count($tokens); $i++) {
        $token = $tokens[$i];
        if (is_string($token)) {
            return $token;
        }
        if (!in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            return $token;
        }
    }
    return null;
}

/**
 * Определяет ранг метода по модификаторам.
 *
 * @param string[] $modifiers
 * @return string|null 'pubstatic'|'pub'|'protected'|'private' или null,
 *                     если модификаторы нестандартные (пропускаем)
 */
function classify(array $modifiers): ?string
{
    $visibility = null;
    $is_static = false;

    foreach ($modifiers as $modifier) {
        match ($modifier) {
            'public'    => $visibility = 'public',
            'protected' => $visibility = 'protected',
            'private'   => $visibility = 'private',
            'static'    => $is_static = true,
            default     => null,
        };
    }

    // Без явного visibility по умолчанию public
    if ($is_static) {
        return in_array($visibility, [null, 'public'], true) ? 'pubstatic' : null;
    }

    return match ($visibility) {
        null, 'public' => 'pub',
        'protected'    => 'protected',
        'private'      => 'private',
        default        => null,
    };
}

/**
 * Проверяет, что ранги методов в кадре класса не убывают.
 *
 * @param array{start: int, ranks: array<int, array{0: string, 1: int}>} $frame
 * @return int количество нарушений
 */
function validate_frame(string $file, array $frame): int
{
    $errors = 0;
    $best = null;  // [числовой ранг, метка] — самый «поздний» из просмотренных

    foreach ($frame['ranks'] as [$rank, $line]) {
        $order = method_order_rank($rank);

        if ($best !== null && $order < $best[0]) {
            printf(
                "%s:%d: метод «%s» идёт после метода с более ранним порядком — нарушен порядок (public static → public → protected → private)\n",
                $file, $line, $rank
            );
            $errors++;
        }

        if ($best === null || $order > $best[0]) {
            $best = [$order, $rank];
        }
    }

    return $errors;
}

/**
 * Числовой порядок ранга: меньше — должно идти раньше.
 *
 * @param string $rank
 * @return int
 */
function method_order_rank(string $rank): int
{
    return match ($rank) {
        'pubstatic' => 1,
        'pub'       => 2,
        'protected' => 3,
        'private'   => 4,
    };
}

// Точка входа
$paths = array_slice($_SERVER['argv'], 1);

if ($paths === []) {
    $paths = [dirname(__DIR__) . '/src'];
}

$expanded = [];
foreach ($paths as $path) {
    if (is_dir($path)) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $item) {
            if ($item->getExtension() === 'php') {
                $expanded[] = $item->getPathname();
            }
        }
    } elseif (is_file($path)) {
        $expanded[] = $path;
    } else {
        fwrite(STDERR, "Путь не найден: {$path}\n");
        exit(2);
    }
}

sort($expanded);

$errors = 0;
foreach ($expanded as $file) {
    $errors += check_file($file);
}

if ($errors === 0) {
    printf("Порядок методов в порядке (проверено файлов: %d)\n", count($expanded));
    exit(0);
}

fwrite(STDERR, "Найдено нарушений порядка: {$errors}\n");
exit(1);