<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The apps choose the nearest of these, so a new kind of weather needs no change here.
 */
enum Weather: string
{
    case Clear = 'clear';
    case Cloudy = 'cloudy';
    case Rain = 'rain';
    case Storm = 'storm';
    case Snow = 'snow';
}
