<?php

namespace App\Http\Requests;

use App\Enums\Sphere;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cadastro/edição de item do checklist. O acesso já é restrito a administradores pela rota.
 */
class ChecklistItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'title'       => trim((string) $this->input('title')),
            'short_title' => trim((string) $this->input('short_title')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // A esfera é escolhida só na criação; na edição o item continua na sua esfera.
            'sphere'      => [$this->route('id') === null ? 'required' : 'prohibited', Rule::in(Sphere::values())],
            'title'       => ['required', 'string', 'min:3', 'max:500'],
            'short_title' => ['required', 'string', 'max:40'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required'       => 'Informe o nome completo do item.',
            'title.min'            => 'O nome do item deve ter pelo menos 3 caracteres.',
            'title.max'            => 'O nome do item deve ter no máximo 500 caracteres.',
            'short_title.required' => 'Informe o nome curto (aparece nas tabelas e no app).',
            'short_title.max'      => 'O nome curto deve ter no máximo 40 caracteres.',
            'sphere.*'             => 'Esfera inválida.',
        ];
    }
}
