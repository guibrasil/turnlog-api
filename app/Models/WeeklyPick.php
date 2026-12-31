<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * The record chosen for one week. It is deleted with its record.
 *
 * `week_of` is a Monday, kept as text such as `2026-12-28`. Laravel's date type
 * would add a time to it on SQLite, and then no search by week would find it.
 */
#[Fillable(['collection_id', 'collection_item_id', 'week_of'])]
class WeeklyPick extends Model {}
