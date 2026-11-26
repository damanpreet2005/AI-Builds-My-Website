<?php

namespace App\Services\Ai;

use RuntimeException;

/**
 * Thrown when the AI cannot give us a usable answer: no key, network down,
 * rate-limited, server error, or a reply we cannot parse. Callers catch this
 * and fall back to a non-AI path instead of crashing.
 */
class AiUnavailableException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $reason = 'unavailable', // no_key | network | rate_limited | server | blocked | bad_response
        public readonly ?int $httpStatus = null,
    ) {
        parent::__construct($message);
    }

    /** Message safe to show the business owner. */
    public function userMessage(): string
    {
        return match ($this->reason) {
            'no_key' => 'The AI isn’t set up yet. Add GEMINI_API_KEY to the .env file, then try again.',
            'rate_limited' => 'The AI is getting too many requests right now. Wait a minute, then try again.',
            'network' => 'We couldn’t reach the AI service. Check the internet connection, then try again.',
            'blocked' => 'The AI declined to answer this request. Try again, or enter the details yourself.',
            'bad_response' => 'The AI sent back an answer we couldn’t use. Try again.',
            default => 'The AI service is down right now. Try again in a few minutes.',
        };
    }
}
