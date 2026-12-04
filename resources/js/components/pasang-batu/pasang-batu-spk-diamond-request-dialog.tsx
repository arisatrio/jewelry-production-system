import { Link } from '@inertiajs/react';
import addIcon from '@ui5/webcomponents-icons/dist/add.js';
import searchIcon from '@ui5/webcomponents-icons/dist/search.js';
import { Icon } from '@ui5/webcomponents-react/Icon';
import { useEffect, useState } from 'react';
import { SpkDiamondStatusBadge } from '@/components/spk/spk-diamond-status-badge';
import { SpkItemThumbnail } from '@/components/spk/spk-item-thumbnail';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    create,
    show,
    spkDiamondRequests,
} from '@/routes/pasang-batu';

type PasangBatuSpkDiamondRequestRow = {
    rowId: number;
    docNo: string;
    spkNo: string | null;
    transDate: string;
    status: string;
    statusLabel: string;
    stoneCountLabel: string;
    spkImageUrl: string | null;
    typeSkuLabel: string | null;
    itemDescription: string | null;
    createdBy: string | null;
    pasangBatu: {
        id: number;
        docNo: string | null;
        statusLabel: string;
    } | null;
};

type PasangBatuSpkDiamondRequestTab = 'pending' | 'with_pasang_batu';

type PasangBatuSpkDiamondRequestMeta = {
    currentPage: number;
    lastPage: number;
    perPage: number;
    total: number;
    tabCounts: Record<PasangBatuSpkDiamondRequestTab, number>;
};

type PasangBatuSpkDiamondRequestResult = {
    requestKey: string;
    rows: PasangBatuSpkDiamondRequestRow[];
    meta: PasangBatuSpkDiamondRequestMeta | null;
    failed: boolean;
};

type PasangBatuSpkDiamondRequestDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

const SEARCH_DEBOUNCE_MS = 300;

const REQUEST_TABS: { id: PasangBatuSpkDiamondRequestTab; label: string }[] = [
    { id: 'pending', label: 'Belum Dibuat Pasang Batu' },
    { id: 'with_pasang_batu', label: 'Sudah Dibuat Pasang Batu' },
];

function createPasangBatuUrl(row: PasangBatuSpkDiamondRequestRow): string {
    return create.url({
        query: {
            spk_diamond_id: String(row.rowId),
        },
    });
}

export function PasangBatuSpkDiamondRequestDialog({
    open,
    onOpenChange,
}: PasangBatuSpkDiamondRequestDialogProps) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="spkAlertModal spkStatusListModal">
                <DialogHeader>
                    <DialogTitle>Permintaan Pasang Batu</DialogTitle>
                    <DialogDescription>
                        SPK Diamond yang siap diproses Pasang Batu, dipisahkan
                        berdasarkan status pembuatan dokumen.
                    </DialogDescription>
                </DialogHeader>
                {open ? <PasangBatuSpkDiamondRequestBody /> : null}
            </DialogContent>
        </Dialog>
    );
}

function PasangBatuSpkDiamondRequestBody() {
    const [tab, setTab] =
        useState<PasangBatuSpkDiamondRequestTab>('pending');
    const [page, setPage] = useState(1);
    const [searchInput, setSearchInput] = useState('');
    const [search, setSearch] = useState('');
    const [result, setResult] =
        useState<PasangBatuSpkDiamondRequestResult | null>(null);
    const requestKey = `${tab}|${page}|${search}`;
    const loading = result?.requestKey !== requestKey;
    const rows = result?.rows ?? [];
    const meta = result?.meta ?? null;

    useEffect(() => {
        const timeoutId = window.setTimeout(() => {
            if (searchInput.trim() !== search) {
                setSearch(searchInput.trim());
                setPage(1);
            }
        }, SEARCH_DEBOUNCE_MS);

        return () => window.clearTimeout(timeoutId);
    }, [searchInput, search]);

    useEffect(() => {
        const controller = new AbortController();
        const query: Record<string, string | number> = {};

        if (tab !== 'pending') {
            query.tab = tab;
        }

        if (page > 1) {
            query.page = page;
        }

        if (search !== '') {
            query.search = search;
        }

        fetch(spkDiamondRequests.url({ query }), {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        })
            .then(async (response) => {
                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }

                const payload = (await response.json()) as {
                    data?: PasangBatuSpkDiamondRequestRow[];
                    meta?: PasangBatuSpkDiamondRequestMeta;
                };

                setResult({
                    requestKey,
                    rows: Array.isArray(payload.data) ? payload.data : [],
                    meta: payload.meta ?? null,
                    failed: false,
                });
            })
            .catch(() => {
                if (controller.signal.aborted) {
                    return;
                }

                setResult({ requestKey, rows: [], meta: null, failed: true });
            });

        return () => controller.abort();
    }, [tab, page, search, requestKey]);

    const selectTab = (nextTab: PasangBatuSpkDiamondRequestTab) => {
        setTab(nextTab);
        setPage(1);
    };

    return (
        <>
            <div className="spkStatusListToolbar spkStoreOrderRequestToolbar">
                <div
                    className="spkSectionTabs spkStoreOrderRequestTabs"
                    role="tablist"
                    aria-label="Status pembuatan Pasang Batu"
                >
                    {REQUEST_TABS.map((tabOption) => (
                        <button
                            key={tabOption.id}
                            type="button"
                            role="tab"
                            aria-selected={tab === tabOption.id}
                            className={[
                                'spkSectionTab',
                                tab === tabOption.id ? 'is-active' : '',
                            ]
                                .filter(Boolean)
                                .join(' ')}
                            onClick={() => selectTab(tabOption.id)}
                        >
                            <span className="spkSectionTabLabel">
                                {tabOption.label}
                                {meta !== null ? (
                                    <span className="spkStoreOrderRequestTabCount">
                                        {meta.tabCounts[
                                            tabOption.id
                                        ].toLocaleString('id-ID')}
                                    </span>
                                ) : null}
                            </span>
                        </button>
                    ))}
                </div>
                <div
                    className="spkTableHeaderSearch--finishing spkStatusListSearch"
                    role="search"
                >
                    <input
                        type="search"
                        className="spkTableHeaderSearchInput--finishing"
                        placeholder="Cari No SPK Diamond, No SPK, item..."
                        value={searchInput}
                        onChange={(event) => setSearchInput(event.target.value)}
                        aria-label="Cari SPK Diamond"
                    />
                    <Icon
                        name={searchIcon}
                        className="spkTableHeaderSearchIcon--finishing"
                    />
                </div>
            </div>

            <div
                className={[
                    'spkAlertModalBody spkStatusListBody',
                    loading && result !== null ? 'is-loading' : '',
                ]
                    .filter(Boolean)
                    .join(' ')}
            >
                {loading && result === null ? (
                    <p className="spkAlertModalEmpty">Memuat data...</p>
                ) : result?.failed ? (
                    <p className="spkAlertModalEmpty">
                        Gagal memuat data. Silakan coba lagi.
                    </p>
                ) : rows.length === 0 ? (
                    <p className="spkAlertModalEmpty">
                        {tab === 'with_pasang_batu'
                            ? 'Tidak ada SPK Diamond yang sudah dibuatkan Pasang Batu.'
                            : 'Tidak ada SPK Diamond yang belum dibuat Pasang Batu.'}
                    </p>
                ) : (
                    <table className="spkAlertModalTable spkReceiptHistoryTable">
                        <thead>
                            <tr>
                                <th>No SPK Diamond</th>
                                <th>No Pasang Batu</th>
                                <th>No SPK</th>
                                <th>Item</th>
                                <th>Tanggal</th>
                                <th>Dibuat Oleh</th>
                                <th className="spkTableColCenter">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((row) => (
                                <tr key={row.rowId}>
                                    <td className="spkAlertModalTableIdentifier">
                                        <div className="flex flex-col items-start gap-1.5">
                                            <span className="whitespace-nowrap">
                                                {row.docNo}
                                            </span>
                                            {tab === 'pending' ? (
                                                <Link
                                                    href={createPasangBatuUrl(
                                                        row,
                                                    )}
                                                    className="spkCreateBtn"
                                                >
                                                    <Icon
                                                        name={addIcon}
                                                        mode="Decorative"
                                                    />
                                                    Tambah Pasang Batu
                                                </Link>
                                            ) : null}
                                        </div>
                                    </td>
                                    <td className="whitespace-nowrap">
                                        {row.pasangBatu !== null ? (
                                            <Link
                                                href={show.url(
                                                    row.pasangBatu.id,
                                                )}
                                                className="spkProduksiLink"
                                            >
                                                {row.pasangBatu.docNo ??
                                                    `#${row.pasangBatu.id}`}
                                            </Link>
                                        ) : (
                                            '—'
                                        )}
                                    </td>
                                    <td className="whitespace-nowrap">
                                        {row.spkNo ?? '—'}
                                    </td>
                                    <td className="spkReceiptHistoryColWrap">
                                        <div className="flex items-start gap-3">
                                            <SpkItemThumbnail
                                                imageUrl={row.spkImageUrl}
                                                spkNo={row.spkNo ?? row.docNo}
                                            />
                                            <div className="flex flex-col">
                                                {row.typeSkuLabel ? (
                                                    <span>
                                                        {row.typeSkuLabel}
                                                    </span>
                                                ) : null}
                                                {row.itemDescription ? (
                                                    <span className="spkAlertModalTableSubText">
                                                        {row.itemDescription}
                                                    </span>
                                                ) : null}
                                                <span className="spkAlertModalTableSubText">
                                                    {row.stoneCountLabel}
                                                </span>
                                            </div>
                                        </div>
                                    </td>
                                    <td className="whitespace-nowrap">
                                        {row.transDate}
                                    </td>
                                    <td>{row.createdBy ?? '—'}</td>
                                    <td className="spkTableColCenter">
                                        <div className="flex flex-col items-center gap-1">
                                            <SpkDiamondStatusBadge
                                                status={row.status}
                                                label={row.statusLabel}
                                            />
                                            {tab === 'with_pasang_batu' &&
                                            row.pasangBatu !== null ? (
                                                <span className="spkAlertModalTableSubText whitespace-nowrap">
                                                    {
                                                        row.pasangBatu
                                                            .statusLabel
                                                    }
                                                </span>
                                            ) : null}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </div>

            {meta !== null && meta.total > 0 ? (
                <div className="spkTableFooter spkStatusListFooter">
                    <div className="spkTableTotal">
                        Total {meta.total.toLocaleString('id-ID')} dokumen
                    </div>
                    <div className="spkPagination">
                        <button
                            type="button"
                            className="spkPageBtn"
                            disabled={loading || meta.currentPage <= 1}
                            onClick={() => setPage(meta.currentPage - 1)}
                        >
                            Sebelumnya
                        </button>
                        <button type="button" className="spkPageBtn is-active">
                            {meta.currentPage}
                        </button>
                        <button
                            type="button"
                            className="spkPageBtn"
                            disabled={
                                loading || meta.currentPage >= meta.lastPage
                            }
                            onClick={() => setPage(meta.currentPage + 1)}
                        >
                            Berikutnya
                        </button>
                    </div>
                </div>
            ) : null}
        </>
    );
}