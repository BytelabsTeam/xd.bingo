<?php

namespace App\Http\Requests\Api\MiniApp\Support;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SupportSendMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'content_type' => ['required', 'in:Text,Media'],
            'body' => ['required_if:content_type,Text', 'nullable', 'string', 'max:5000'],
            'media_ref' => ['required_if:content_type,Media', 'nullable', 'string', 'max:500'],
            'media_kind' => ['required_if:content_type,Media', 'nullable', 'in:Image,Voice,Video,Document'],
            'reply_to_message_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'reply_to_client_message_id' => ['sometimes', 'nullable', 'uuid'],
            'client_message_id' => ['required', 'uuid'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->filled('reply_to_message_id') && $this->filled('reply_to_client_message_id')) {
                $validator->errors()->add(
                    'reply_to_client_message_id',
                    'reply_to_message_id and reply_to_client_message_id are mutually exclusive.',
                );
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function toCorePayload(): array
    {
        $payload = [
            'content_type' => (string) $this->input('content_type'),
            'client_message_id' => (string) $this->input('client_message_id'),
        ];

        if ($this->filled('body')) {
            $payload['body'] = (string) $this->input('body');
        }
        if ($this->filled('media_ref')) {
            $payload['media_ref'] = (string) $this->input('media_ref');
        }
        if ($this->filled('media_kind')) {
            $payload['media_kind'] = (string) $this->input('media_kind');
        }
        if ($this->filled('reply_to_client_message_id')) {
            $payload['reply_to_client_message_id'] = (string) $this->input('reply_to_client_message_id');
        } elseif ($this->filled('reply_to_message_id')) {
            $payload['reply_to_message_id'] = (int) $this->integer('reply_to_message_id');
        }

        return $payload;
    }
}
