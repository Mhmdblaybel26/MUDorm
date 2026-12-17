<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Validation refusals that carry the frontend's translation keys, so the field
 * messages appear in the reader's language:
 *   422 { message, errors: { field: [english text] }, codes: { field: "apply.errLatin" } }
 */
class FormErrors extends RuntimeException
{
    /** @param array<string,string> $codes field => translation key */
    public function __construct(public readonly array $codes)
    {
        parent::__construct('Some answers need attention.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'errors' => array_map(fn ($code) => [$code], $this->codes),
            'codes' => $this->codes,
        ], 422);
    }
}
