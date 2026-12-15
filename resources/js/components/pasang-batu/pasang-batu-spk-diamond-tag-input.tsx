import { Input } from '@ui5/webcomponents-react/Input';
import { SuggestionItem } from '@ui5/webcomponents-react/SuggestionItem';
import { useEffect, useState } from 'react';
import { spkDiamonds as searchPasangBatuSpkDiamonds } from '@/routes/pasang-batu/select';

export type SpkDiamondSuggestion = {
    rowId: number;
    docNo: string;
    spkNo: string | null;
    statusLabel: string;
};

type PasangBatuSpkDiamondTagInputProps = {
    draft: string;
    selectedDocNo: string;
    isSelected: boolean;
    isNew: boolean;
    disabled?: boolean;
    invalid?: boolean;
    allowMountingId?: number | null;
    onDraftChange: (value: string) => void;
    onSelectExisting: (suggestion: SpkDiamondSuggestion) => void;
    onCreateNew: (docNo: string) => void;
};

export function PasangBatuSpkDiamondTagInput({
    draft,
    selectedDocNo,
    isSelected,
    isNew,
    disabled = false,
    invalid = false,
    allowMountingId = null,
    onDraftChange,
    onSelectExisting,
    onCreateNew,
}: PasangBatuSpkDiamondTagInputProps) {
    const [suggestions, setSuggestions] = useState<SpkDiamondSuggestion[]>([]);
    const trimmedDraft = draft.trim();
    const showTag = isSelected || isNew;

    useEffect(() => {
        if (showTag || trimmedDraft === '') {
            return;
        }

        const controller = new AbortController();
        const timeout = window.setTimeout(() => {
            void fetch(
                searchPasangBatuSpkDiamonds.url({
                    query: {
                        search: trimmedDraft,
                        allowMountingId:
                            allowMountingId !== null && allowMountingId > 0
                                ? allowMountingId
                                : undefined,
                        limit: 10,
                    },
                }),
                {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    signal: controller.signal,
                },
            )
                .then(async (response) => {
                    if (!response.ok) {
                        throw new Error('Gagal memuat SPK Diamond');
                    }

                    const payload = (await response.json()) as {
                        data: SpkDiamondSuggestion[];
                    };

                    setSuggestions(payload.data ?? []);
                })
                .catch((error: unknown) => {
                    if (
                        error instanceof DOMException &&
                        error.name === 'AbortError'
                    ) {
                        return;
                    }

                    setSuggestions([]);
                });
        }, 250);

        return () => {
            window.clearTimeout(timeout);
            controller.abort();
        };
    }, [trimmedDraft, showTag, allowMountingId]);

    if (showTag) {
        return (
            <div className="spkCreateSelectorValue">
                <strong>{selectedDocNo || '—'}</strong>
            </div>
        );
    }

    const visibleSuggestions = trimmedDraft === '' ? [] : suggestions;
    const hasExactMatch = visibleSuggestions.some(
        (suggestion) =>
            suggestion.docNo.toLowerCase() === trimmedDraft.toLowerCase(),
    );

    return (
        <div className="spkCreateSelectorInputWrap">
            <Input
                accessibleName="No. SPK Diamond pasang batu"
                placeholder="Ketik No. SPK Diamond, pilih atau buat baru"
                showSuggestions
                value={draft}
                valueState={invalid ? 'Negative' : 'None'}
                disabled={disabled}
                onInput={(event) => onDraftChange(event.target.value ?? '')}
                onSelectionChange={(event) => {
                    const item = event.detail.item as unknown as HTMLElement;
                    const rowId = Number(item.dataset.rowId ?? 0);

                    if (item.dataset.createNew === '1') {
                        onCreateNew(trimmedDraft);

                        return;
                    }

                    const selected = suggestions.find(
                        (suggestion) => suggestion.rowId === rowId,
                    );

                    if (selected) {
                        onSelectExisting(selected);
                    }
                }}
            >
                {visibleSuggestions.map((suggestion) => (
                    <SuggestionItem
                        key={suggestion.rowId}
                        text={suggestion.docNo}
                        additionalText={[
                            suggestion.spkNo,
                            suggestion.statusLabel,
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                        data-row-id={suggestion.rowId}
                    />
                ))}
                {trimmedDraft !== '' && !hasExactMatch ? (
                    <SuggestionItem
                        key="create-new"
                        text={`Buat baru: ${trimmedDraft}`}
                        data-create-new="1"
                    />
                ) : null}
            </Input>
        </div>
    );
}
