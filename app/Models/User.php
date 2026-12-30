<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SocialProvider;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email'])]
#[Hidden(['password', 'remember_token', 'picture_version'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public function collection(): HasOne
    {
        return $this->hasOne(Collection::class);
    }

    public function wishlist(): HasOne
    {
        return $this->hasOne(Wishlist::class);
    }

    public function collectionItems(): HasManyThrough
    {
        return $this->hasManyThrough(CollectionItem::class, Collection::class);
    }

    public function wishlistItems(): HasManyThrough
    {
        return $this->hasManyThrough(WishlistItem::class, Wishlist::class);
    }

    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    /**
     * The ways this collector can sign in.
     *
     * @return array<int, string>
     */
    public function providers(): array
    {
        // Without a refresh token, the collector has stopped using Apple with Turnlog.
        $social = $this->socialAccounts()
            ->whereNot(fn (Builder $query): Builder => $query
                ->where('provider', SocialProvider::Apple)
                ->whereNull('refresh_token'))
            ->pluck('provider')->map->value->unique()->sort()->values()->all();

        return $this->email_verified_at === null ? $social : ['email', ...$social];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
        ];
    }
}
