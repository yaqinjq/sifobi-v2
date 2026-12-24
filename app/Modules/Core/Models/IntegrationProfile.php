<?php

namespace App\Modules\Core\Models;

use App\Models\Scopes\TenantScope;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class IntegrationProfile extends Model
{
    use LogsActivity;


    protected $fillable = [
        'tenant_id',
        'code',
        'name',
        'provider',
        'base_url',
        'auth_mode',
        'auth_token',
        'auth_username',
        'auth_password',
        'auth_type',
        'api_token',
        'username',
        'password',
        'outlet_sync_path',
        'meta',
        'is_active',
        'last_synced_at',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('master-data')
            ->logFillable()
            // Kredensial integrasi jangan pernah masuk log — cukup catat bahwa
            // profilnya berubah, bukan isi token/password-nya. Meta ikut
            // dikecualikan karena bisa memuat token callback.
            ->logExcept(['auth_token', 'auth_username', 'auth_password', 'api_token', 'username', 'password', 'meta'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'is_active' => 'boolean',
            'last_synced_at' => 'datetime',
        ];
    }

    /*
     * Token/password integrasi tersimpan terenkripsi. Nilai lama yang masih
     * teks biasa (profil Wipro/OCIA sebelum perubahan ini) tetap terbaca
     * apa adanya dan otomatis terenkripsi saat profil disimpan ulang,
     * supaya integrasi yang sudah jalan tidak putus.
     */
    protected function authToken(): Attribute
    {
        return $this->encryptedCredential();
    }

    protected function apiToken(): Attribute
    {
        return $this->encryptedCredential();
    }

    protected function authPassword(): Attribute
    {
        return $this->encryptedCredential();
    }

    protected function password(): Attribute
    {
        return $this->encryptedCredential();
    }

    private function encryptedCredential(): Attribute
    {
        return Attribute::make(
            get: function (?string $value): ?string {
                if ($value === null || $value === '') {
                    return $value;
                }

                try {
                    return Crypt::decryptString($value);
                } catch (DecryptException) {
                    return $value;
                }
            },
            set: function (?string $value): ?string {
                if ($value === null || $value === '') {
                    return $value;
                }

                try {
                    Crypt::decryptString($value);

                    return $value;
                } catch (DecryptException) {
                    return Crypt::encryptString($value);
                }
            },
        );
    }
}
