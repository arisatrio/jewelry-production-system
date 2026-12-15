import acceptIcon from '@ui5/webcomponents-icons/dist/accept.js';
import declineIcon from '@ui5/webcomponents-icons/dist/decline.js';
import editIcon from '@ui5/webcomponents-icons/dist/edit.js';
import paperPlaneIcon from '@ui5/webcomponents-icons/dist/paper-plane.js';
import { router } from '@inertiajs/react';
import { useMemo, useState, type ReactNode } from 'react';
import { Button } from '@ui5/webcomponents-react/Button';
import { Icon } from '@ui5/webcomponents-react/Icon';
import type { PasangBatuStones } from '@/components/pasang-batu/pasang-batu-stone-tables';
import { PasangBatuDetailBatuSection } from '@/components/pasang-batu/pasang-batu-detail-batu-section';
import type { PasangBatuBatuDetail } from '@/components/pasang-batu/pasang-batu-detail-batu-section';
import {
    SpkApprovalTimelinePanel,
    type SpkApprovalTimelineEvent,
} from '@/components/spk/spk-approval-timeline-panel';

type PasangBatuDetailItem = {
    id: number;
    docNo: string | null;
    processName: string | null;
    status: string | null;
    statusLabel: string;
    craftsmanId: number | null;
    craftsmanName: string | null;
    sendCraftsmanDate: string | null;
    receivedCraftsmanDate: string | null;
    notes: string | null;
    weightFrame: string | null;
    weightDiamond: string | null;
    totalWeight: string | null;
    weightFinishGoods: string | null;
    shrink: string | null;
    shrinkPercent: string | null;
    stones: PasangBatuStones;
    batuDetail: PasangBatuBatuDetail;
};

type PasangBatuWorkflowStatus = {
    key: string;
    label: string;
    stageIndex: number;
    stages: Array<{ key: string; label: string }>;
};

type ApprovalFooterColumn = {
    title: string;
    name: string;
    date: string;
};

type ApprovalHistoryEvent = {
    status: string;
    statusLabel: string;
    approve: string;
    notes: string | null;
    createdBy: string | null;
    createdAt: string | null;
};

type PasangBatuApprovalAbilities = {
    canSubmit: boolean;
    canEdit: boolean;
    canOpenEdit: boolean;
    canDelete: boolean;
    canManagerApprove: boolean;
    canComplete: boolean;
    status: string;
    statusLabel: string;
};

type PasangBatuDetailProps = {
    diamondMountingItem: PasangBatuDetailItem;
    workflowStatus: PasangBatuWorkflowStatus;
    approvalHistory: ApprovalHistoryEvent[];
    approvalFooter: ApprovalFooterColumn[];
    approval: PasangBatuApprovalAbilities;
    backHref: string;
    editHref: string;
    submitUrl: string;
    managerApproveUrl: string;
    completeUrl: string;
    spkInformasiAside: ReactNode;
};

function displayValue(value: string | null | undefined): string {
    const trimmed = value?.trim() ?? '';

    return trimmed !== '' ? trimmed : '—';
}

function formatShrinkPercentDisplay(value: string): string {
    const trimmed = value.trim();

    if (trimmed === '') {
        return '';
    }

    return trimmed.endsWith('%') ? trimmed : `${trimmed}%`;
}

function formatMountedStonePcs(pcs: number): string {
    if (pcs <= 0) {
        return '—';
    }

    return pcs.toLocaleString('id-ID');
}

function formatMountedStoneCrt(carat: number): string {
    if (carat <= 0) {
        return '—';
    }

    return carat.toLocaleString('id-ID', {
        minimumFractionDigits: 3,
        maximumFractionDigits: 3,
    });
}

function formatDateTime(value: string | null): string {
    if (!value) {
        return '—';
    }

    const [datePart, timePart] = value.split(' ');

    if (!datePart) {
        return value;
    }

    const [year, month, day] = datePart.split('-');

    if (!year || !month || !day) {
        return value;
    }

    const dateLabel = `${day}/${month}/${year}`;

    return timePart ? `${dateLabel} ${timePart.slice(0, 5)}` : dateLabel;
}

export function PasangBatuDetail({
    diamondMountingItem,
    workflowStatus,
    approvalHistory,
    approvalFooter,
    approval,
    backHref,
    editHref,
    submitUrl,
    managerApproveUrl,
    completeUrl,
    spkInformasiAside,
}: PasangBatuDetailProps) {
    const [submitting, setSubmitting] = useState(false);
    const [batuTab, setBatuTab] = useState<
        'terpasang' | 'kebutuhan' | 'retur'
    >('terpasang');
    const activeStageIndex = workflowStatus.stageIndex;
    const statusStages = workflowStatus.stages;

    const approvalTimeline = useMemo<SpkApprovalTimelineEvent[]>(
        () =>
            approvalHistory.map((event) => ({
                source: 'Pasang Batu',
                status: event.status,
                statusLabel: event.statusLabel,
                approve: event.approve,
                notes: event.notes,
                createdBy: event.createdBy,
                createdAt: event.createdAt,
            })),
        [approvalHistory],
    );

    const mountedStoneTotals = diamondMountingItem.batuDetail.mountedTotals;

    const submitToManager = () => {
        if (!submitUrl || !approval.canSubmit) {
            return;
        }

        setSubmitting(true);
        router.post(
            submitUrl,
            {},
            {
                preserveScroll: true,
                onFinish: () => setSubmitting(false),
            },
        );
    };

    const approveByManager = () => {
        if (!managerApproveUrl || !approval.canManagerApprove) {
            return;
        }

        setSubmitting(true);
        router.post(
            managerApproveUrl,
            {},
            {
                preserveScroll: true,
                onFinish: () => setSubmitting(false),
            },
        );
    };

    const markComplete = () => {
        if (!completeUrl || !approval.canComplete) {
            return;
        }

        setSubmitting(true);
        router.post(
            completeUrl,
            {},
            {
                preserveScroll: true,
                onFinish: () => setSubmitting(false),
            },
        );
    };

    return (
        <div className="spkDetailShell">
            <div className="spkDetailStack">
                <div className="spkTopBarCard">
                    <div className="spkTopBarMain">
                        <div className="spkTopBarLeft">
                            <div className="spkDocTitleBlock">
                                <div className="spkDocTitleRow">
                                    <h1 className="spkDocTitle">
                                        {displayValue(
                                            diamondMountingItem.docNo,
                                        )}
                                    </h1>
                                    {diamondMountingItem.processName
                                        ?.toLowerCase()
                                        .includes('repar') ? (
                                        <span className="spkTableBadge spkTableBadge--reparasi">
                                            {diamondMountingItem.processName}
                                        </span>
                                    ) : null}
                                </div>
                            </div>

                            <div
                                className="spkStatusPipeline"
                                aria-label="Status Dokumen Pasang Batu"
                            >
                                {statusStages.map((stage, index) => (
                                    <div
                                        key={stage.key}
                                        className={[
                                            'spkStatusStage',
                                            index === activeStageIndex
                                                ? 'is-active'
                                                : '',
                                            index < activeStageIndex
                                                ? 'is-done'
                                                : '',
                                        ]
                                            .filter(Boolean)
                                            .join(' ')}
                                    >
                                        {stage.label}
                                    </div>
                                ))}
                            </div>
                        </div>

                        <div className="spkControlBarRight">
                            <div className="spkHeaderActions">
                                {((approval.canSubmit && submitUrl) ||
                                    (approval.canManagerApprove &&
                                        managerApproveUrl)) && (
                                    <div className="spkApprovalActions">
                                        {approval.canSubmit && submitUrl ? (
                                            <Button
                                                design="Emphasized"
                                                icon={paperPlaneIcon}
                                                disabled={submitting}
                                                onClick={submitToManager}
                                            >
                                                {submitting
                                                    ? 'Mengirim...'
                                                    : 'Kirim ke Manager Produksi'}
                                            </Button>
                                        ) : null}
                                        {approval.canManagerApprove &&
                                        managerApproveUrl ? (
                                            <Button
                                                design="Positive"
                                                className="spkApprovalApproveBtn"
                                                icon={paperPlaneIcon}
                                                disabled={submitting}
                                                onClick={approveByManager}
                                            >
                                                {submitting
                                                    ? 'Memproses...'
                                                    : 'Approve'}
                                            </Button>
                                        ) : null}
                                    </div>
                                )}
                                {approval.canComplete && completeUrl ? (
                                    <button
                                        type="button"
                                        className="spkHeaderActionBtn spkHeaderActionBtn--positive spkHeaderTextActionBtn"
                                        disabled={submitting}
                                        onClick={markComplete}
                                    >
                                        <Icon
                                            name={acceptIcon}
                                            mode="Decorative"
                                        />
                                        {submitting
                                            ? 'Memproses...'
                                            : 'Selesai'}
                                    </button>
                                ) : null}
                                {approval.canOpenEdit ? (
                                    <button
                                        type="button"
                                        className="spkHeaderActionBtn"
                                        aria-label="Edit"
                                        title="Edit Dokumen Pasang Batu"
                                        disabled={submitting}
                                        onClick={() => router.visit(editHref)}
                                    >
                                        <Icon
                                            name={editIcon}
                                            mode="Decorative"
                                        />
                                    </button>
                                ) : null}
                                <button
                                    type="button"
                                    className="spkHeaderActionBtn spkHeaderActionBtn--danger"
                                    aria-label="Tutup"
                                    title="Tutup"
                                    disabled={submitting}
                                    onClick={() => router.visit(backHref)}
                                >
                                    <Icon
                                        name={declineIcon}
                                        mode="Decorative"
                                    />
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div className="spkDetailBody">
                    <div className="spkDetailPageLayout">
                        <div className="spkDetailPageAside">
                            {spkInformasiAside}
                        </div>

                        <section className="spkMainPanel spkMainPanel--detailPage">
                            <div className="spkInformasiProduksiBody">
                                <div
                                    className="spkSectionTabs spkPasangBatuDetailMainTabs"
                                    role="tablist"
                                    aria-label="Detail Pasang Batu"
                                >
                                    <button
                                        type="button"
                                        role="tab"
                                        aria-selected
                                        className="spkSectionTab is-active"
                                    >
                                        <span className="spkSectionTabLabel">
                                            Pasang Batu
                                        </span>
                                    </button>
                                </div>

                                <div
                                    role="tabpanel"
                                    aria-label="Pasang Batu"
                                    className="spkPasangBatuDetailMainTabPanel"
                                >
                                    <section className="spkShowSection spkPasangBatuDetailDocTabSection">
                                        <div className="jewelCadDetailInfoLayout coranDetailInfoLayout">
                                        <table className="spkItemMetaTable spkItemMetaTable--sm jewelCadDetailNotesTable">
                                            <tbody>
                                                <tr>
                                                    <th scope="row">Proses</th>
                                                    <td>
                                                        {displayValue(
                                                            diamondMountingItem.processName,
                                                        )}
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <th scope="row">
                                                        Pengrajin
                                                    </th>
                                                    <td>
                                                        {displayValue(
                                                            diamondMountingItem.craftsmanName,
                                                        )}
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <th scope="row">
                                                        Kirim ke Pengrajin
                                                    </th>
                                                    <td>
                                                        {formatDateTime(
                                                            diamondMountingItem.sendCraftsmanDate,
                                                        )}
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <th scope="row">
                                                        Terima dari Pengrajin
                                                    </th>
                                                    <td>
                                                        {formatDateTime(
                                                            diamondMountingItem.receivedCraftsmanDate,
                                                        )}
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <th scope="row">Catatan</th>
                                                    <td>
                                                        {displayValue(
                                                            diamondMountingItem.notes,
                                                        )}
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                        <table className="spkItemMetaTable spkItemMetaTable--sm jewelCadDetailNotesTable">
                                            <tbody>
                                                <tr>
                                                    <th scope="row">
                                                        Berat Rangka (g)
                                                    </th>
                                                    <td>
                                                        {displayValue(
                                                            diamondMountingItem.weightFrame,
                                                        )}
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <th scope="row">
                                                        Berat Batu (g)
                                                    </th>
                                                    <td>
                                                        {displayValue(
                                                            diamondMountingItem.weightDiamond,
                                                        )}
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <th scope="row">
                                                        Total PCS Batu Terpasang
                                                    </th>
                                                    <td>
                                                        {formatMountedStonePcs(
                                                            mountedStoneTotals.pcs,
                                                        )}
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <th scope="row">
                                                        Total CRT Batu Terpasang
                                                    </th>
                                                    <td>
                                                        {formatMountedStoneCrt(
                                                            mountedStoneTotals.carat,
                                                        )}
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <th scope="row">
                                                        Total Berat (g)
                                                    </th>
                                                    <td>
                                                        {displayValue(
                                                            diamondMountingItem.totalWeight,
                                                        )}
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <th scope="row">
                                                        Berat Barang Jadi (g)
                                                    </th>
                                                    <td>
                                                        {displayValue(
                                                            diamondMountingItem.weightFinishGoods,
                                                        )}
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <th scope="row">
                                                        Susut (g)
                                                    </th>
                                                    <td>
                                                        {displayValue(
                                                            diamondMountingItem.shrink,
                                                        )}
                                                        {diamondMountingItem.shrinkPercent ? (
                                                            <>
                                                                {' '}
                                                                (
                                                                <span className="spkShrinkPercent">
                                                                    {formatShrinkPercentDisplay(
                                                                        diamondMountingItem.shrinkPercent,
                                                                    )}
                                                                </span>
                                                                )
                                                            </>
                                                        ) : null}
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                        </div>
                                    </section>

                                    <div
                                        className="spkSectionTabs spkPasangBatuDetailBatuTabs"
                                        role="tablist"
                                        aria-label="Detail batu Pasang Batu"
                                    >
                                        {(
                                            [
                                                {
                                                    id: 'terpasang' as const,
                                                    label: 'Batu Terpasang',
                                                },
                                                {
                                                    id: 'kebutuhan' as const,
                                                    label: 'Kebutuhan Batu',
                                                },
                                                {
                                                    id: 'retur' as const,
                                                    label: 'Retur Batu',
                                                },
                                            ] as const
                                        ).map((item) => (
                                            <button
                                                key={item.id}
                                                type="button"
                                                role="tab"
                                                aria-selected={
                                                    batuTab === item.id
                                                }
                                                className={[
                                                    'spkSectionTab',
                                                    batuTab === item.id
                                                        ? 'is-active'
                                                        : '',
                                                ]
                                                    .filter(Boolean)
                                                    .join(' ')}
                                                onClick={() =>
                                                    setBatuTab(item.id)
                                                }
                                            >
                                                <span className="spkSectionTabLabel">
                                                    {item.label}
                                                </span>
                                            </button>
                                        ))}
                                    </div>

                                    <div
                                        role="tabpanel"
                                        aria-label={
                                            batuTab === 'terpasang'
                                                ? 'Batu Terpasang'
                                                : batuTab === 'kebutuhan'
                                                  ? 'Kebutuhan Batu'
                                                  : 'Retur Batu'
                                        }
                                        className="spkPasangBatuDetailBatuTabPanel"
                                    >
                                        <PasangBatuDetailBatuSection
                                            tab={batuTab}
                                            batuDetail={
                                                diamondMountingItem.batuDetail
                                            }
                                            stones={
                                                diamondMountingItem.stones
                                            }
                                        />
                                    </div>
                                </div>

                                {approvalFooter.length > 0 ? (
                                    <div className="spkShowBottom">
                                        <footer
                                            className="spkApprovalFooter spkApprovalFooter--splitEnds"
                                            aria-label="Persetujuan"
                                        >
                                            {approvalFooter.map((column) => (
                                                <div
                                                    key={column.title}
                                                    className="spkApprovalFooterCol"
                                                >
                                                    <div className="spkApprovalFooterTitle">
                                                        {column.title}
                                                    </div>
                                                    <div className="spkApprovalFooterMeta">
                                                        <div className="spkApprovalFooterMetaRow">
                                                            <span className="spkApprovalFooterMetaLabel">
                                                                Nama
                                                            </span>
                                                            <span className="spkApprovalFooterMetaValue">
                                                                {displayValue(
                                                                    column.name,
                                                                )}
                                                            </span>
                                                        </div>
                                                        <div className="spkApprovalFooterMetaRow">
                                                            <span className="spkApprovalFooterMetaLabel">
                                                                Tanggal
                                                            </span>
                                                            <span className="spkApprovalFooterMetaValue">
                                                                {displayValue(
                                                                    column.date,
                                                                )}
                                                            </span>
                                                        </div>
                                                    </div>
                                                </div>
                                            ))}
                                        </footer>
                                    </div>
                                ) : null}

                                {approvalTimeline.length > 0 ? (
                                    <section className="spkShowSection">
                                        <h3 className="spkShowSectionTitle">
                                            Riwayat
                                        </h3>
                                        <SpkApprovalTimelinePanel
                                            events={approvalTimeline}
                                        />
                                    </section>
                                ) : null}
                            </div>
                        </section>
                    </div>
                </div>
            </div>
        </div>
    );
}
