<?php

namespace App\Http\Requests;

use App\Models\Inventario;
use Illuminate\Foundation\Http\FormRequest;

class CambioAreaPdfRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user || ! $user->activo) {
            return false;
        }

        $inventario = $this->route('inventario');

        return $inventario instanceof Inventario
            && \App\Services\ReportesFormatosQueryService::puedeDescargarPdfInventario($user, $inventario);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'motivo' => ['nullable', 'string', 'max:500'],
            'jefe_destino' => ['nullable', 'string', 'max:255'],
            'campos_pdf' => ['nullable', 'array'],
            'campos' => ['nullable', 'array'],
        ];
    }

    public function camposSeleccionados(): ?array
    {
        if ($this->has('campos_pdf')) {
            return (array) $this->input('campos_pdf', []);
        }

        if ($this->has('campos')) {
            return (array) $this->input('campos', []);
        }

        return null;
    }
}
