<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Models\Review;

trait ReviewResponses
{
    private function reviewSummary(Review $review): array
    {
        return [
            'id' => $review->id,
            'booking_id' => $review->booking_id,
            'rating' => $review->rating,
            'comment' => $review->comment,
            'created_at' => $review->created_at->toDateString(),
            'owner_reply' => $review->owner_reply,
            'owner_replied_at' => $review->owner_replied_at?->toISOString(),
        ];
    }
}
