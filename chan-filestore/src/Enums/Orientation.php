<?php

namespace IH\Enums;

/**
 * Ориентация медиа-файла для системного тега сортировки.
 *
 * horizontal — шире высоты, vertical — выше ширины. universal — квадратный
 * файл либо файл, у которого ориентацию определить нельзя (видеоформаты:
 * размеры не читаются из заголовка без отдельного инструментария).
 */
enum Orientation: string
{
    case horizontal = 'horizontal';
    case vertical   = 'vertical';
    case universal  = 'universal';
}
