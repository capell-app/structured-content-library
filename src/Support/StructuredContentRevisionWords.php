<?php

declare(strict_types=1);

namespace Capell\StructuredContentLibrary\Support;

/**
 * What a revision recorded, in the reader's language and with the names the form gives its fields.
 */
final class StructuredContentRevisionWords
{
    public static function event(string $event): string
    {
        return match ($event) {
            'published' => (string) __('capell-structured-content-library::admin.revision_event_published'),
            'restored' => (string) __('capell-structured-content-library::admin.revision_event_restored'),
            default => $event,
        };
    }

    public static function field(string $column): string
    {
        return match ($column) {
            'site_id' => (string) __('capell-structured-content-library::admin.site'),
            'type' => (string) __('capell-structured-content-library::admin.type'),
            'status' => (string) __('capell-structured-content-library::admin.status'),
            'title' => (string) __('capell-structured-content-library::admin.title'),
            'slug' => (string) __('capell-structured-content-library::admin.slug'),
            'summary' => (string) __('capell-structured-content-library::admin.summary'),
            'content' => (string) __('capell-structured-content-library::admin.content'),
            'payload' => (string) __('capell-structured-content-library::admin.revision_type_details'),
            'published_at' => (string) __('capell-structured-content-library::admin.published_at'),
            'expires_at' => (string) __('capell-structured-content-library::admin.expires_at'),
            'sort_order' => (string) __('capell-structured-content-library::admin.sort_order'),
            'translations' => (string) __('capell-structured-content-library::admin.translations'),
            default => $column,
        };
    }
}
