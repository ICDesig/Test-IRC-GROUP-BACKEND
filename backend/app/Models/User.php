<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'first_name',
        'last_name',
        'login',
        'email',
        'password',
        'phone',
        'position',
        'department',
        'role',
        'is_active',
        'first_login',
        'address',
        'hire_date',
        'login_suggestions',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'hire_date' => 'date',
        'password' => 'hashed',
        'is_active' => 'boolean',
        'first_login' => 'boolean',
        'login_suggestions' => 'array',
    ];

    /**
     * Générer 5 suggestions de login à partir du prénom et nom
     */
    public static function generateLoginSuggestions(string $firstName, string $lastName): array
    {
        $firstName = strtolower(self::removeAccents($firstName));
        $lastName = strtolower(self::removeAccents($lastName));
        
        $suggestions = [
            $firstName . '.' . $lastName,                           // Format 1: prenom.nom
            substr($firstName, 0, 1) . $lastName,                   // Format 2: pnom
            $firstName . '_' . $lastName,                           // Format 3: prenom_nom
            $lastName . '.' . $firstName,                           // Format 4: nom.prenom
            $firstName . substr($lastName, 0, 3),                   // Format 5: prenom + 3 lettres du nom
        ];

        return $suggestions;
    }

    /**
     * Sélectionner le premier login disponible
     */
    public static function selectAvailableLogin(array $suggestions): string
    {
        foreach ($suggestions as $suggestion) {
            if (!self::where('login', $suggestion)->exists()) {
                return $suggestion;
            }
        }

        // Si tous sont pris, ajouter un nombre
        $baseSuggestion = $suggestions[0];
        $counter = 1;
        
        while (self::where('login', $baseSuggestion . $counter)->exists()) {
            $counter++;
        }

        return $baseSuggestion . $counter;
    }

    /**
     * Supprimer les accents
     */
    private static function removeAccents(string $str): string
    {
        $unwanted_array = [
            'á'=>'a', 'à'=>'a', 'â'=>'a', 'ä'=>'a', 'ã'=>'a', 'å'=>'a',
            'é'=>'e', 'è'=>'e', 'ê'=>'e', 'ë'=>'e',
            'í'=>'i', 'ì'=>'i', 'î'=>'i', 'ï'=>'i',
            'ó'=>'o', 'ò'=>'o', 'ô'=>'o', 'ö'=>'o', 'õ'=>'o',
            'ú'=>'u', 'ù'=>'u', 'û'=>'u', 'ü'=>'u',
            'ý'=>'y', 'ÿ'=>'y',
            'ç'=>'c', 'ñ'=>'n'
        ];
        
        return strtr($str, $unwanted_array);
    }

    /**
     * Accesseur pour le nom complet
     */
    public function getFullNameAttribute(): string
    {
        return "{$this->first_name} {$this->last_name}";
    }

    /**
     * Relation avec les logs d'activité
     */
    public function activityLogs()
    {
        return $this->hasMany(ActivityLog::class);
    }

    /**
     * Vérifier si l'utilisateur est admin
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Vérifier si l'utilisateur est actif
     */
    public function isActive(): bool
    {
        return $this->is_active === true;
    }

    /**
     * Scopes
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeByRole($query, $role)
    {
        return $query->where('role', $role);
    }

    public function scopeSearch($query, $search)
    {
        return $query->where(function ($q) use ($search) {
            $q->where('first_name', 'like', "%{$search}%")
                ->orWhere('last_name', 'like', "%{$search}%")
                ->orWhere('login', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('position', 'like', "%{$search}%");
        });
    }
    protected $appends = ['has_password'];

/**
 * Vérifier si l'utilisateur a un mot de passe
 */
public function getHasPasswordAttribute(): bool
{
    return !is_null($this->password);
}
}