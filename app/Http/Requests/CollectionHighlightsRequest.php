<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasTimeZone;
use Illuminate\Foundation\Http\FormRequest;

class CollectionHighlightsRequest extends FormRequest
{
    use HasTimeZone;
}
