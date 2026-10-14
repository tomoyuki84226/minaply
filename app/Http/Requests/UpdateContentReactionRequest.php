<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateContentReactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'reaction' => ['present', 'nullable', Rule::in(['good', 'bad'])],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reaction.present' => '評価を指定してください。',
            'reaction.in' => '評価はgoodまたはbadを指定してください。',
        ];
    }
}
