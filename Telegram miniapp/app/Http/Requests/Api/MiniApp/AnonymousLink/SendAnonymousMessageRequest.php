<?php

namespace App\Http\Requests\Api\MiniApp\AnonymousLink;

use App\DTO\AnonymousLink\AnonymousLinkMessagePayload;
use App\Enums\MessageContentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SendAnonymousMessageRequest extends FormRequest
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
            'content_type' => ['required', 'string', Rule::in([
                MessageContentType::Text->value,
                MessageContentType::Media->value,
            ])],
            'body' => ['required_if:content_type,'.MessageContentType::Text->value, 'nullable', 'string', 'max:5000'],
            'media_ref' => ['required_if:content_type,'.MessageContentType::Media->value, 'nullable', 'string', 'max:500'],
            'media_kind' => ['required_if:content_type,'.MessageContentType::Media->value, 'nullable', 'string', Rule::in(['Image', 'Voice', 'Video', 'Document'])],
            'slug' => ['required', 'string', 'max:255'],
        ];
    }

    public function slug(): string
    {
        return (string) $this->input('slug');
    }

    public function toPayload(): AnonymousLinkMessagePayload
    {
        return AnonymousLinkMessagePayload::fromArray($this->only([
            'content_type',
            'body',
            'media_ref',
            'media_kind',
        ]));
    }
}
