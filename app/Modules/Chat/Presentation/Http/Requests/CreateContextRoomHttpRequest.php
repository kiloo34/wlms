<?php

declare(strict_types=1);

namespace App\Modules\Chat\Presentation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class CreateContextRoomHttpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', 'in:workspace,project'],
            'context_id' => ['required', 'uuid'],
        ];
    }
}
