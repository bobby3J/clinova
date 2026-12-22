import { useEffect, useState } from "react";
import { Link } from "react-router";
import AppShell from "../../components/AppShell";
import BottomNav from "../../components/BottomNav";
import MobileTopBar from "../../components/MobileTopBar";
import { CardsIcon, ChevronLeftIcon, FolderIcon, SparkleIcon } from "../../components/icons";
import { getSubjects, getTopics } from "../../lib/studyLibrary";
import { getCards, getDecks } from "../../lib/flashcards";
import { useAuth } from "../../context/AuthContext";
import type { Subject, Topic } from "../../types/studyLibrary";
import type { Flashcard } from "../../types/flashcards";

/**
 * No flip, no reveal, no quality rating — just a plain, scrollable list of
 * standalone study-point statements for the chosen topic. Each published
 * deck's cards are fetched and flattened into one list; a topic typically
 * has exactly one auto-generated deck, so this reads as a single digest of
 * key facts rather than deck-by-deck sections.
 */
export default function Flashcards() {
  const { user } = useAuth();

  const [subjects, setSubjects] = useState<Subject[]>([]);
  const [selectedSubject, setSelectedSubject] = useState<Subject | null>(null);
  const [topics, setTopics] = useState<Topic[]>([]);
  const [loadingTopics, setLoadingTopics] = useState(true);

  const [selectedTopic, setSelectedTopic] = useState<Topic | null>(null);
  const [cards, setCards] = useState<Flashcard[]>([]);
  const [loadingCards, setLoadingCards] = useState(false);
  const [cardsError, setCardsError] = useState<string | null>(null);

  useEffect(() => {
    getSubjects(user?.track ?? undefined)
      .then((res) => setSubjects(res.data))
      .catch(() => {
        // The subject list just stays empty — the topic picker shows an
        // empty state rather than a hard error for this.
      })
      .finally(() => setLoadingTopics(false));
  }, [user?.track]);

  function openSubject(subject: Subject) {
    setSelectedSubject(subject);
    setLoadingTopics(true);
    getTopics(subject.id)
      .then((res) => setTopics(res.data))
      .catch(() => {
        // Topics list stays empty.
      })
      .finally(() => setLoadingTopics(false));
  }

  async function openTopic(topic: Topic) {
    setSelectedTopic(topic);
    setCardsError(null);
    setLoadingCards(true);
    try {
      const decksRes = await getDecks(topic.id);
      const cardLists = await Promise.all(
        decksRes.data.map((deck) => getCards(deck.id).then((res) => res.data)),
      );
      setCards(cardLists.flat());
    } catch {
      setCardsError("Couldn't load flashcards for this topic. Check your connection and try again.");
    } finally {
      setLoadingCards(false);
    }
  }

  function backToTopics() {
    setSelectedTopic(null);
    setCards([]);
    setCardsError(null);
  }

  return (
    <AppShell background="bg-gray-50">
      <MobileTopBar />
      <div className="px-5 pt-6 pb-28 lg:mx-auto lg:max-w-xl lg:px-0 lg:pt-0 lg:pb-0">
        <div className="mb-6 flex items-center gap-3">
          {selectedTopic ? (
            <button type="button" onClick={backToTopics} className="text-gray-500">
              <ChevronLeftIcon className="h-5 w-5" />
            </button>
          ) : selectedSubject ? (
            <button
              type="button"
              onClick={() => setSelectedSubject(null)}
              className="text-gray-500"
            >
              <ChevronLeftIcon className="h-5 w-5" />
            </button>
          ) : (
            <Link to="/" className="text-gray-500">
              <ChevronLeftIcon className="h-5 w-5" />
            </Link>
          )}
          <h1 className="text-lg font-semibold text-gray-800 lg:text-2xl">
            {selectedTopic ? selectedTopic.name : "Flashcards"}
          </h1>
        </div>

        {!selectedTopic ? (
          <>
            <p className="mb-4 text-xs text-gray-400">
              Pick a topic to review its key study points.
            </p>

            {!selectedSubject ? (
              <TopicPickerList
                loading={loadingTopics}
                items={subjects}
                onSelect={openSubject}
                emptyText="No subjects available yet."
              />
            ) : (
              <TopicPickerList
                loading={loadingTopics}
                items={topics}
                onSelect={openTopic}
                emptyText="No topics in this subject yet."
              />
            )}
          </>
        ) : loadingCards ? (
          <div className="flex flex-col gap-3">
            {[1, 2, 3].map((i) => (
              <div key={i} className="h-20 animate-pulse rounded-2xl bg-gray-100" />
            ))}
          </div>
        ) : cardsError ? (
          <p className="text-sm text-error-600">{cardsError}</p>
        ) : cards.length === 0 ? (
          <div className="flex flex-col items-center justify-center gap-2 rounded-2xl border border-dashed border-gray-200 py-16 text-center">
            <CardsIcon className="h-6 w-6 text-gray-300" />
            <p className="text-xs text-gray-400">No flashcards for this topic yet.</p>
          </div>
        ) : (
          <ul className="flex flex-col gap-3">
            {cards.map((card) => (
              <li
                key={card.id}
                className="rounded-2xl border border-gray-100 bg-white p-4 shadow-theme-sm"
              >
                <p className="text-sm text-gray-700">{card.content}</p>
              </li>
            ))}
          </ul>
        )}
      </div>

      <BottomNav />
    </AppShell>
  );
}

function TopicPickerList<T extends { id: number; name: string }>({
  loading,
  items,
  onSelect,
  emptyText,
}: {
  loading: boolean;
  items: T[];
  onSelect: (item: T) => void;
  emptyText: string;
}) {
  if (loading) {
    return (
      <div className="flex flex-col gap-2">
        {[1, 2, 3].map((i) => (
          <div key={i} className="h-14 animate-pulse rounded-2xl bg-gray-100" />
        ))}
      </div>
    );
  }

  if (items.length === 0) {
    return (
      <div className="flex flex-col items-center justify-center gap-2 rounded-2xl border border-dashed border-gray-200 py-16 text-center">
        <FolderIcon className="h-6 w-6 text-gray-300" />
        <p className="text-xs text-gray-400">{emptyText}</p>
      </div>
    );
  }

  return (
    <ul className="flex flex-col gap-3">
      {items.map((item) => (
        <li key={item.id}>
          <button
            type="button"
            onClick={() => onSelect(item)}
            className="flex w-full items-center gap-3 rounded-2xl border border-gray-100 bg-white p-4 text-left shadow-theme-sm"
          >
            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-50 text-brand-500">
              <SparkleIcon className="h-4 w-4" />
            </span>
            <span className="text-sm font-semibold text-gray-800">{item.name}</span>
          </button>
        </li>
      ))}
    </ul>
  );
}
