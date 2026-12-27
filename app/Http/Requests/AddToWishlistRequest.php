<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AddToWishlistRequest extends FormRequest
{
    /** @return array<string, array<string>> */
    public function rules(): array
    {
        return [
            'discogs_id' => ['nullable', 'required_without:collection_item_id', 'integer', 'min:1'],
            'collection_item_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
