<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CreditCategory extends Model
{
    use Concerns\BelongsToCompany;

    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'name',
        'slug',
        'color',
        'icon',
        'description',
        'min_amount',
        'max_amount',
        'penalty_grace_days',
        'penalty_rate',
        'penalty_fixed_amount',
        'active',
        'form_type',
    ];

    protected $casts = [
        'min_amount' => 'decimal:2',
        'max_amount' => 'decimal:2',
        'penalty_grace_days' => 'integer',
        'penalty_rate' => 'decimal:2',
        'penalty_fixed_amount' => 'decimal:2',
        'active' => 'boolean',
        'deleted_at' => 'datetime',
    ];

    /*
     * DISEÑO del formulario de la prenda (NO es el id de la categoría).
     * Se obtiene con CreditCategory::layoutFor($categoryId) a partir de form_type,
     * así cada empresa puede tener sus propias categorías de vehículos, joyas, etc.
     */
    const CATEGORIA_VEHICULO = 1;
    const CATEGORIA_JOYAS = 2;
    const CATEGORIA_GARRAFAS = 3;
    const CATEGORIA_ARTICULOS = 4;

    /** form_type => diseño del formulario. */
    public const FORM_TYPES = [
        'vehicle' => self::CATEGORIA_VEHICULO,
        'jewelry' => self::CATEGORIA_JOYAS,
        'gas' => self::CATEGORIA_GARRAFAS,
        'article' => self::CATEGORIA_ARTICULOS,
    ];

    public const FORM_TYPE_LABELS = [
        'vehicle' => 'Vehículo (placa, chasis, motor)',
        'jewelry' => 'Joya (material, quilates, peso)',
        'gas' => 'Garrafa',
        'article' => 'Artículo (marca, modelo, serie)',
    ];

    /** @var array<int, int> */
    private static array $layoutCache = [];

    /** Diseño de formulario (1 vehículo, 2 joya, 3 garrafa, 4 artículo) de una categoría por su id. */
    public static function layoutFor(int|string|null $categoryId): int
    {
        $id = (int) $categoryId;
        if ($id <= 0) {
            return self::CATEGORIA_ARTICULOS;
        }

        return self::$layoutCache[$id] ??= self::FORM_TYPES[
            static::withoutGlobalScopes()->withTrashed()->whereKey($id)->value('form_type') ?? 'article'
        ] ?? self::CATEGORIA_ARTICULOS;
    }

    public function getLayoutAttribute(): int
    {
        return self::FORM_TYPES[$this->form_type ?? 'article'] ?? self::CATEGORIA_ARTICULOS;
    }

    /** Vehículos y joyas permiten editar el interés al crear el préstamo. */
    public function interestRateEditable(): bool
    {
        return in_array($this->layout, [self::CATEGORIA_VEHICULO, self::CATEGORIA_JOYAS], true);
    }

    /** Íconos que se pueden elegir para una categoría (clase de Bootstrap Icons => nombre). */
    const ICONS = [
        'bi-truck' => 'Vehículo',
        'bi-car-front' => 'Auto',
        'bi-bicycle' => 'Bicicleta / moto',
        'bi-gem' => 'Joya',
        'bi-watch' => 'Reloj',
        'bi-fire' => 'Garrafa / gas',
        'bi-phone' => 'Celular',
        'bi-tablet' => 'Tablet',
        'bi-laptop' => 'Computadora',
        'bi-pc-display' => 'PC de escritorio',
        'bi-display' => 'Monitor',
        'bi-tv' => 'Televisor',
        'bi-printer' => 'Impresora',
        'bi-camera' => 'Cámara',
        'bi-controller' => 'Consola / juegos',
        'bi-headphones' => 'Audio',
        'bi-speaker' => 'Parlante',
        'bi-music-note-beamed' => 'Instrumento',
        'bi-snow' => 'Heladera',
        'bi-plug' => 'Electrodoméstico',
        'bi-fan' => 'Ventilador',
        'bi-lightning-charge' => 'Generador',
        'bi-tools' => 'Herramienta',
        'bi-hammer' => 'Construcción',
        'bi-lamp' => 'Mueble / hogar',
        'bi-bag' => 'Ropa / bolsos',
        'bi-book' => 'Libros',
        'bi-house' => 'Inmueble',
        'bi-file-earmark-text' => 'Documento',
        'bi-box-seam' => 'Otro artículo',
    ];

    /** Ícono sugerido según el número o el nombre de la categoría (el que se usaba antes de poder elegirlo). */
    public static function guessIcon(?string $name, ?int $id = null): string
    {
        $name = mb_strtoupper((string) $name);

        $layout = $id ? self::layoutFor($id) : null;

        return match (true) {
            $layout === self::CATEGORIA_VEHICULO => 'bi-truck',
            $layout === self::CATEGORIA_JOYAS => 'bi-gem',
            $layout === self::CATEGORIA_GARRAFAS => 'bi-fire',
            str_contains($name, 'CELULAR') || str_contains($name, 'TELEF') => 'bi-phone',
            str_contains($name, 'COMPU') || str_contains($name, 'LAPTOP') => 'bi-laptop',
            str_contains($name, 'HELADER') || str_contains($name, 'REFRI') => 'bi-snow',
            str_contains($name, 'ELECTRO') => 'bi-plug',
            str_contains($name, 'HERRAM') => 'bi-tools',
            str_contains($name, 'TELEV') || str_starts_with($name, 'TV') || str_contains($name, ' TV') => 'bi-tv',
            str_contains($name, 'JOYA') => 'bi-gem',
            str_contains($name, 'GARRAF') => 'bi-fire',
            str_contains($name, 'VEHIC') || str_contains($name, 'AUTO') => 'bi-truck',
            str_contains($name, 'MOTO') || str_contains($name, 'BICI') => 'bi-bicycle',
            str_contains($name, 'ROPA') => 'bi-bag',
            default => 'bi-box-seam',
        };
    }

    /** Clase del ícono a mostrar: el elegido o, si no tiene, el sugerido. */
    public function getIconClassAttribute(): string
    {
        return isset(self::ICONS[$this->icon ?? '']) ? $this->icon : self::guessIcon($this->name, $this->id);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function rules(): HasMany
    {
        return $this->hasMany(CreditCategoryRule::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }
}
