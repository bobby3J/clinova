/**
 * Matches FlashcardResource exactly (api/app/Domain/Flashcards/Http/Resources/FlashcardResource.php).
 * A card is a single standalone study-point statement — no question/answer
 * flip, no spaced-repetition scheduling.
 */
export interface Flashcard {
  id: number;
  deck_id: number;
  content: string;
  order: number;
}

export interface FlashcardDeck {
  id: number;
  topic_id: number;
  title: string;
  description: string | null;
  card_count?: number;
}
