<?php

namespace App\Modules\Management\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

final class StoreOperationalCloseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('finance.manage') === true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'cutoff_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.CarbonImmutable::today((string) config('orders.timezone'))->toDateString()],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'cutoff_date.required' => 'Elegí la fecha de inicio del período abierto.',
            'cutoff_date.date_format' => 'Ingresá una fecha válida con el formato AAAA-MM-DD.',
            'cutoff_date.before_or_equal' => 'La fecha de cierre no puede ser posterior a hoy.',
            'note.string' => 'La nota debe ser un texto.',
            'note.max' => 'La nota no puede tener más de 500 caracteres.',
        ];
    }
}
