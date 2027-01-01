<?php

declare(strict_types=1);

namespace App\Enums;

enum Mood: string
{
    case Relax = 'relax';
    case Focus = 'focus';
    case Dance = 'dance';
    case Dinner = 'dinner';
}
