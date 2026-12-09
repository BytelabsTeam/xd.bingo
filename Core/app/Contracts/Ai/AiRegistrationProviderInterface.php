<?php

namespace App\Contracts\Ai;

use App\DTO\Ai\DesiredAppearanceExtractionResult;
use App\DTO\Ai\LocationResolutionResult;
use App\DTO\Ai\ProfileTextSynthesisResult;
use App\DTO\Ai\SoftTagsExtractionResult;
use App\Enums\TagType;

interface AiRegistrationProviderInterface
{
    /**
     * Location-phase extraction (city/country/province). No user-facing reply.
     *
     * @param  list<array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $context
     */
    public function resolveLocation(array $messages, array $context = []): LocationResolutionResult;

    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $context
     */
    public function synthesizeProfileSelfText(array $messages, array $context = []): ProfileTextSynthesisResult;

    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $context
     */
    public function synthesizeProfileDesiredText(array $messages, array $context = []): ProfileTextSynthesisResult;

    /**
     * Catalog-select Self soft tags (non-Appearance).
     *
     * @param  list<array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $context
     */
    public function extractSelfSoftTags(array $messages, array $context = []): SoftTagsExtractionResult;

    /**
     * Catalog-select Desired Appearance tags grouped by facet.
     *
     * @param  list<array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $context
     */
    public function extractDesiredAppearanceTags(array $messages, array $context = []): DesiredAppearanceExtractionResult;

    /**
     * Catalog-select Desired soft tags (non-Appearance).
     *
     * @param  list<array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $context
     */
    public function extractDesiredSoftTags(array $messages, array $context = []): SoftTagsExtractionResult;

    /**
     * Translate a canonical Persian tag name into each requested locale.
     *
     * @param  list<string>  $targetLocales  Non-canonical app locales (e.g. ['en']).
     * @return array<string, string> Map of locale => translated label.
     */
    public function translateTag(string $name, TagType $type, array $targetLocales): array;
}
