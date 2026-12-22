import { apiGet } from "./api";
import type { ApiListResponse } from "../types/common";
import type { Flashcard, FlashcardDeck } from "../types/flashcards";

/**
 * Read-only, same shape as admin/src/lib/flashcards.ts's read side — this
 * app never creates/edits/publishes/deletes decks or cards, only browses
 * what's already published. FlashcardDeckController::index() and
 * FlashcardController::index() already scope to published-only for any
 * caller who isn't admin/lecturer, so there's nothing to replicate
 * client-side.
 */

export function getDecks(topicId: number) {
  return apiGet<ApiListResponse<FlashcardDeck>>(
    `/flashcards/decks?topic_id=${topicId}`,
  );
}

export function getCards(deckId: number) {
  return apiGet<ApiListResponse<Flashcard>>(`/flashcards/decks/${deckId}/cards`);
}
