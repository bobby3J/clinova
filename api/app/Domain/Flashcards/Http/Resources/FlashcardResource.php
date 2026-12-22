<?php

namespace App\Domain\Flashcards\Http\Resources;

use App\Domain\Flashcards\Models\Flashcard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Flashcard
 */
class FlashcardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'deck_id' => $this->deck_id,
            'content' => $this->content,
            'order' => $this->order,
        ];
    }
}
