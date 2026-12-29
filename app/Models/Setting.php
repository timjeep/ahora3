<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    use HasUuids;

    public const TYPE_TEXT = 'text';

    public const TYPE_INTEGER = 'integer';

    public const TYPE_DECIMAL = 'decimal';

    public const TYPE_BOOLEAN = 'boolean';

    public const TYPE_MODEL = 'model';

    /**
     * Models a setting may point at. The key is stored in model_type.
     *
     * @var array<string, class-string<Model>>
     */
    public const MODELS = [
        'contractor' => Contractor::class,
        'client' => Client::class,
        'user' => User::class,
        'site' => Site::class,
        'currency' => Currency::class,
        'country' => Country::class,
        'role' => Role::class,
    ];

    public $incrementing = false;

    protected $fillable = [
        'key',
        'type',
        'value',
        'model_type',
        'model_id',
    ];

    protected $appends = [
        'display',
        'type_label',
    ];

    /**
     * @return list<array{value: string, name: string}>
     */
    public static function typeChoices(): array
    {
        return [
            ['value' => self::TYPE_TEXT, 'name' => 'Text'],
            ['value' => self::TYPE_INTEGER, 'name' => 'Integer'],
            ['value' => self::TYPE_DECIMAL, 'name' => 'Decimal'],
            ['value' => self::TYPE_BOOLEAN, 'name' => 'Boolean'],
            ['value' => self::TYPE_MODEL, 'name' => 'Model'],
        ];
    }

    /**
     * @return list<string>
     */
    public static function types(): array
    {
        return array_column(self::typeChoices(), 'value');
    }

    /**
     * @return list<array{value: string, name: string}>
     */
    public static function modelChoices(): array
    {
        $choices = [];
        foreach (self::MODELS as $key => $class) {
            $choices[] = ['value' => $key, 'name' => class_basename($class)];
        }

        return $choices;
    }

    protected function display(): Attribute
    {
        return Attribute::get(fn (): string => $this->displayValue());
    }

    protected function typeLabel(): Attribute
    {
        return Attribute::get(function (): string {
            foreach (self::typeChoices() as $choice) {
                if ($choice['value'] === $this->type) {
                    return $choice['name'];
                }
            }

            return (string) $this->type;
        });
    }

    public function displayValue(): string
    {
        if ($this->type === self::TYPE_BOOLEAN) {
            return $this->value === '1' ? 'Yes' : 'No';
        }

        if ($this->type === self::TYPE_MODEL) {
            return $this->modelLabel();
        }

        return (string) ($this->value ?? '');
    }

    public function modelLabel(): string
    {
        $class = self::MODELS[$this->model_type] ?? null;
        $typeName = collect(self::modelChoices())->firstWhere('value', $this->model_type)['name'] ?? (string) $this->model_type;

        if (! $class || ! $this->model_id) {
            return $typeName;
        }

        $record = $class::query()->find($this->model_id);
        $name = $record?->name ?? $this->model_id;

        return $typeName.': '.$name;
    }
}
