<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\LibrarySort;
use App\Enums\SortOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListLibraryRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'sort' => ['sometimes', Rule::enum(LibrarySort::class)],
            'order' => ['sometimes', Rule::enum(SortOrder::class)],
            'q' => ['sometimes', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ];
    }

    public function sort(): LibrarySort
    {
        return $this->enum('sort', LibrarySort::class) ?? LibrarySort::AddedAt;
    }

    public function order(): ?SortOrder
    {
        return $this->enum('order', SortOrder::class);
    }
}
