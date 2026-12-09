<?php
namespace App\Services;

use App\Models\Business;

class DesignBriefService
{
    public function isDesignInstruction(?string $text): bool
    {
        if (! $text) return false;
        return (bool) preg_match('/\b(website|homepage|responsive layout|color palette|typography|design reference|section)\b/i', $text)
            && (bool) preg_match('/\b(create|build|make|include|use|design|do not copy)\b/i', $text);
    }

    public function referenceUrl(?string $brief): ?string
    {
        if (! $brief || ! preg_match('/\b(reference|inspiration)\b/i', $brief)) return null;
        if (! preg_match('~https?://[^\s\)\]>]+~i', $brief, $match)) return null;
        return rtrim($match[0], '.,;');
    }

    public function brief(Business $business): string
    {
        $saved = $business->metadata_json['design_brief'] ?? null;
        if (is_string($saved) && trim($saved) !== '') return trim($saved);
        return $this->isDesignInstruction($business->description) ? trim($business->description) : '';
    }

    public function reference(Business $business): ?string
    {
        return $business->metadata_json['design_reference_url'] ?? $this->referenceUrl($this->brief($business));
    }

    public function isContaminatedFact(Business $business, string $key, string $value): bool
    {
        if ($this->isDesignInstruction($value)) return true;
        $reference = $this->reference($business);
        return $reference && str_contains($key, 'url') && rtrim($value, '/') === rtrim($reference, '/');
    }
}
