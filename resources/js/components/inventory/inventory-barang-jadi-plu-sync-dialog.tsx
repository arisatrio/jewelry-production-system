import { router } from '@inertiajs/react';
import { Button } from '@ui5/webcomponents-react/Button';
import { MessageStrip } from '@ui5/webcomponents-react/MessageStrip';
import { useEffect, useMemo, useState } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    apply as applyPluSync,
    preview as previewPluSync,
} from '@/routes/inventory/barang-jadi/plu-sync';

type PluSyncPreviewRow = {
    rowId: number;
    spkNo: string;
    productionPluCurrent: string | null;
    productionPluAfter: string | null;
    issueLabels: string[];
    canApply: boolean;
    inventorySpkCurrent: string | null;
    inventorySpkAfter: string | null;
};

type PluSyncPreviewResponse = {
    available: boolean;
    truncated: boolean;
    summary: {
        total: number;
        canApply: number;
        cannotApply: number;
    };
    rows: PluSyncPreviewRow[];
};

type InventoryBarangJadiPluSyncDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onApplied?: (message: string) => void;
};

function readXsrfToken(): string {
    const row = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='));

    if (!row) {
        return '';
    }

    return decodeURIComponent(row.slice('XSRF-TOKEN='.length));
}

function displaySpk(value: string | null | undefined): string {
    const text = value?.trim() ?? '';

    return text !== '' ? text : '—';
}

function formatFieldChange(
    current: string | null | undefined,
    after: string | null | undefined,
): string {
    const from = displaySpk(current);
    const to = after?.trim() ?? '';

    if (to === '') {
        return from;
    }

    if (from === to) {
        return from;
    }

    return `${from} → ${to}`;
}

export function InventoryBarangJadiPluSyncDialog({
    open,
    onOpenChange,
    onApplied,
}: InventoryBarangJadiPluSyncDialogProps) {
    const [loading, setLoading] = useState(false);
    const [loadFailed, setLoadFailed] = useState(false);
    const [saving, setSaving] = useState(false);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);
    const [preview, setPreview] = useState<PluSyncPreviewResponse | null>(null);
    const [selectedRowIds, setSelectedRowIds] = useState<number[]>([]);

    useEffect(() => {
        if (!open) {
            return;
        }

        setLoading(true);
        setLoadFailed(false);
        setErrorMessage(null);
        setPreview(null);
        setSelectedRowIds([]);

        void fetch(previewPluSync.url(), {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        })
            .then(async (response) => {
                if (!response.ok) {
                    throw new Error('preview');
                }

                const payload =
                    (await response.json()) as PluSyncPreviewResponse;

                setPreview(payload);

                const defaultSelected = (payload.rows ?? [])
                    .filter((row) => row.canApply)
                    .map((row) => row.rowId);

                setSelectedRowIds(defaultSelected);
            })
            .catch(() => {
                setLoadFailed(true);
            })
            .finally(() => {
                setLoading(false);
            });
    }, [open]);

    const selectedSet = useMemo(
        () => new Set(selectedRowIds),
        [selectedRowIds],
    );

    const applicableSelectedCount = useMemo(() => {
        if (preview === null) {
            return 0;
        }

        return preview.rows.filter(
            (row) => row.canApply && selectedSet.has(row.rowId),
        ).length;
    }, [preview, selectedSet]);

    const toggleRow = (rowId: number, checked: boolean) => {
        setSelectedRowIds((current) => {
            if (checked) {
                return current.includes(rowId)
                    ? current
                    : [...current, rowId];
            }

            return current.filter((id) => id !== rowId);
        });
    };

    const handleSave = async () => {
        if (applicableSelectedCount === 0) {
            setErrorMessage('Pilih minimal satu SPK yang dapat disinkronkan.');

            return;
        }

        setSaving(true);
        setErrorMessage(null);

        try {
            const response = await fetch(applyPluSync.url(), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': readXsrfToken(),
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    row_ids: selectedRowIds,
                }),
            });

            const payload = (await response.json().catch(() => ({}))) as {
                message?: string;
                errors?: Record<string, string[]>;
            };

            if (!response.ok) {
                const fieldError = Object.values(payload.errors ?? {})
                    .flat()
                    .find((message) => message.trim() !== '');

                setErrorMessage(
                    fieldError ??
                        payload.message ??
                        'Gagal menyimpan sinkronisasi PLU.',
                );

                return;
            }

            onOpenChange(false);
            onApplied?.(
                payload.message ?? 'Sinkronisasi PLU berhasil disimpan.',
            );
            router.reload({ only: ['items', 'pluSummary', 'skuSummary'] });
        } catch {
            setErrorMessage('Gagal menyimpan sinkronisasi PLU.');
        } finally {
            setSaving(false);
        }
    };

    const rows = preview?.rows ?? [];

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="flex max-h-[90vh] w-[min(96vw,72rem)] max-w-[72rem] flex-col gap-4 overflow-hidden sm:max-w-[72rem]">
                <DialogHeader>
                    <DialogTitle>Sinkronisasi PLU</DialogTitle>
                    <DialogDescription>
                        Selaraskan PLU dan nomor SPK antara SPK produksi dan
                        tabel inventory (bolak-balik). Perubahan baru diterapkan
                        setelah Anda menekan Simpan.
                    </DialogDescription>
                </DialogHeader>

                {loading ? (
                    <p className="text-muted-foreground text-sm">
                        Memuat pratinjau…
                    </p>
                ) : null}

                {loadFailed ? (
                    <MessageStrip design="Negative" hideCloseButton>
                        Gagal memuat pratinjau sinkronisasi PLU.
                    </MessageStrip>
                ) : null}

                {errorMessage ? (
                    <MessageStrip design="Negative" hideCloseButton>
                        {errorMessage}
                    </MessageStrip>
                ) : null}

                {!loading && !loadFailed && preview !== null ? (
                    <>
                        <div className="flex flex-wrap gap-2 text-sm">
                            <span>
                                Total temuan:{' '}
                                <strong>
                                    {preview.summary.total.toLocaleString(
                                        'id-ID',
                                    )}
                                </strong>
                            </span>
                            <span>
                                Dapat disinkronkan:{' '}
                                <strong className="text-green-700">
                                    {preview.summary.canApply.toLocaleString(
                                        'id-ID',
                                    )}
                                </strong>
                            </span>
                        </div>

                        {preview.truncated ? (
                            <MessageStrip design="Critical" hideCloseButton>
                                Pratinjau dibatasi 1.000 baris pertama. Selesaikan
                                batch ini lalu buka lagi untuk sisa data.
                            </MessageStrip>
                        ) : null}

                        {rows.length === 0 ? (
                            <MessageStrip design="Positive" hideCloseButton>
                                Semua PLU sudah selaras. Tidak ada yang perlu
                                disinkronkan.
                            </MessageStrip>
                        ) : (
                            <div className="spkTableScroll min-h-0 flex-1">
                                <table className="spkTable text-sm">
                                    <thead>
                                        <tr>
                                            <th className="w-10" />
                                            <th>No. SPK</th>
                                            <th>PLU produksi</th>
                                            <th>Masalah</th>
                                            <th>SPK inventory</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {rows.map((row) => {
                                            const checked = selectedSet.has(
                                                row.rowId,
                                            );

                                            return (
                                                <tr
                                                    key={row.rowId}
                                                    className={
                                                        row.canApply
                                                            ? undefined
                                                            : 'opacity-70'
                                                    }
                                                >
                                                    <td className="text-center">
                                                        <input
                                                            type="checkbox"
                                                            checked={checked}
                                                            disabled={
                                                                !row.canApply ||
                                                                saving
                                                            }
                                                            aria-label={`Pilih ${row.spkNo}`}
                                                            onChange={(event) =>
                                                                toggleRow(
                                                                    row.rowId,
                                                                    event.target
                                                                        .checked,
                                                                )
                                                            }
                                                        />
                                                    </td>
                                                    <td className="whitespace-nowrap font-medium">
                                                        {row.spkNo}
                                                    </td>
                                                    <td className="whitespace-nowrap">
                                                        {formatFieldChange(
                                                            row.productionPluCurrent,
                                                            row.productionPluAfter,
                                                        )}
                                                    </td>
                                                    <td>
                                                        <ul className="list-disc pl-4">
                                                            {row.issueLabels.map(
                                                                (issue) => (
                                                                    <li
                                                                        key={`${row.rowId}-${issue}`}
                                                                    >
                                                                        {issue}
                                                                    </li>
                                                                ),
                                                            )}
                                                        </ul>
                                                    </td>
                                                    <td className="whitespace-nowrap">
                                                        {formatFieldChange(
                                                            row.inventorySpkCurrent,
                                                            row.inventorySpkAfter,
                                                        )}
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </>
                ) : null}

                <DialogFooter className="flex flex-row justify-end gap-2">
                    <Button
                        design="Transparent"
                        disabled={saving}
                        onClick={() => onOpenChange(false)}
                    >
                        Batal
                    </Button>
                    <Button
                        design="Emphasized"
                        disabled={
                            saving ||
                            loading ||
                            loadFailed ||
                            applicableSelectedCount === 0
                        }
                        onClick={() => void handleSave()}
                    >
                        {saving ? 'Menyimpan…' : 'Simpan'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}