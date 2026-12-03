<?php

namespace App\Http\Requests\Admin;

use App\Enums\NewsType;
use App\Rules\NoEmbeddedCode;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class NewsRequest extends FormRequest
{
    /**
     * Les cases à cocher non cochées ne sont pas envoyées : on les normalise en booléens.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_published' => $this->boolean('is_published'),
            'is_online' => $this->boolean('is_online'),
            'donations_enabled' => $this->boolean('donations_enabled'),
            'meeting_url' => trim((string) $this->input('meeting_url')) ?: null,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(NewsType::class)],
            'excerpt' => ['required', 'string', 'max:500'],
            'content' => ['required', 'string', 'max:60000'],
            'event_date' => ['nullable', 'date'],
            'location' => ['nullable', 'string', 'max:255'],
            // Option du type « Conférence » : conférence en ligne avec un lien Google Meet
            'is_online' => ['exclude_unless:type,'.NewsType::Conference->value, 'boolean'],
            'meeting_url' => [
                'exclude_unless:type,'.NewsType::Conference->value,
                'nullable',
                'required_if:is_online,true',
                'string',
                'max:255',
                'url:https',
                'regex:#^https://meet\.google\.com/[A-Za-z0-9_\-/]+(\?[A-Za-z0-9_\-=&%.]*)?$#',
            ],
            // Option du type « Conférence » : dons libres entre un minimum et un maximum (FCFA)
            'donations_enabled' => ['exclude_unless:type,'.NewsType::Conference->value, 'boolean'],
            'donation_min' => ['exclude_unless:type,'.NewsType::Conference->value, 'exclude_unless:donations_enabled,true', 'required', 'integer', 'min:100', 'max:10000000'],
            'donation_max' => ['exclude_unless:type,'.NewsType::Conference->value, 'exclude_unless:donations_enabled,true', 'required', 'integer', 'gte:donation_min', 'max:10000000'],
            'book_id' => ['nullable', 'exists:books,id'],
            'published_at' => ['nullable', 'date'],
            'is_published' => ['boolean'],
            'cover_file' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'extensions:jpeg,png,jpg,webp', 'max:4096', 'dimensions:max_width=6000,max_height=6000', new NoEmbeddedCode],
            'remove_cover' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => 'titre',
            'type' => 'type',
            'excerpt' => 'extrait',
            'content' => 'contenu',
            'event_date' => 'date de l\'événement',
            'location' => 'lieu',
            'meeting_url' => 'lien Google Meet',
            'donation_min' => 'don minimum',
            'donation_max' => 'don maximum',
            'book_id' => 'livre lié',
            'published_at' => 'date de publication',
            'cover_file' => 'image de couverture',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'meeting_url.required_if' => 'Collez le lien Google Meet de la conférence en ligne.',
            'meeting_url.url' => 'Le lien Google Meet doit commencer par https://meet.google.com/.',
            'meeting_url.regex' => 'Le lien Google Meet doit commencer par https://meet.google.com/.',
        ];
    }
}
