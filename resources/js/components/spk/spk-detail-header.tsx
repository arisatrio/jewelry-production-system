import { router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import deleteIcon from '@ui5/webcomponents-icons/dist/delete.js';
import acceptIcon from '@ui5/webcomponents-icons/dist/accept.js';
import chainLinkIcon from '@ui5/webcomponents-icons/dist/chain-link.js';
import editIcon from '@ui5/webcomponents-icons/dist/edit.js';
import navBackIcon from '@ui5/webcomponents-icons/dist/nav-back.js';
import navigationLeftIcon from '@ui5/webcomponents-icons/dist/navigation-left-arrow.js';
import navigationRightIcon from '@ui5/webcomponents-icons/dist/navigation-right-arrow.js';
import printIcon from '@ui5/webcomponents-icons/dist/print.js';
import { Repeat } from 'lucide-react';
import { Button } from '@ui5/webcomponents-react/Button';
import { Icon } from '@ui5/webcomponents-react/Icon';
import ProductionController from '@/actions/App/Http/Controllers/ProductionController';
import { destroy as spkDestroy, form as spkForm } from '@/routes/spk';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { SpkApprovalActions, type SpkApprovalAbilities } from '@/components/spk/spk-approval-actions';
import {
    SpkApprovalTimelinePanel,
    type SpkApprovalTimelineEvent,
} from '@/components/spk/spk-approval-timeline-panel';
import { SpkBarcode } from '@/components/spk/spk-barcode';
import { SpkBarcodeDialog } from '@/components/spk/spk-barcode-dialog';
import { SpkChangeProductionTypeDialog } from '@/components/spk/spk-change-production-type-dialog';
import {
    SpkShareLinkDialog,
    SpkWhatsappShareLink,
} from '@/components/spk/spk-share-link-dialog';
import { SpkCraftsmanReportSection } from '@/components/spk/spk-craftsman-report-section';
import { SpkGoldReportTable } from '@/components/spk/spk-gold-report-table';
import {
    SpkInformasiProduksiAsideSection,
    SpkInformasiProduksiPanel,
} from '@/components/spk/spk-informasi-produksi-panel';
import { SpkBatuPanel } from '@/components/spk/spk-batu-panel';
import { SpkBarangJadiPluPanel } from '@/components/spk/spk-barang-jadi-plu-panel';
import { SpkMountedStonesPanel } from '@/components/spk/spk-mounted-stones-panel';
import type { SpkApprovalFooterColumn } from '@/components/spk/spk-informasi-produksi-panel';
import { SpkProcessPanel } from '@/components/spk/spk-process-panel';
import { SpkProductionControlReportSection } from '@/components/spk/spk-production-control-report';
import { SpkShrinkReportTable } from '@/components/spk/spk-shrink-report-table';
import { SpkStoneReportTable } from '@/components/spk/spk-stone-report-table';
import { SpkTypeBadge } from '@/components/spk/spk-type-badge';
import type {
    SpkCraftsmanReportCard,
    SpkDetail,
    SpkGoldReport,
    SpkItemDetail,
    SpkNavigation,
    SpkProcessTab,
    SpkProductionControlReport,
    SpkShrinkReport,
    SpkChainItem,
    SpkComponentItem,
    SpkChainReceiptSummary,
    SpkComponentReceiptSummary,
    SpkDiamondSummary,
    SpkDiamondDocumentRow,
    SpkBarangJadiPluList,
    SpkMountedStonesDetail,
    SpkStoneItem,
    SpkStoneReport,
} from '@/components/spk/types';

export type { SpkNavigation };

type MainSectionTab = string;

const REPORT_SECTION_IDS = new Set([
    'laporan',
    'laporan-susut',
    'laporan-emas',
    'laporan-batu',
    'laporan-kontrol',
    'laporan-pengrajin',
]);

function normalizeMainSection(section: string): MainSectionTab {
    if (REPORT_SECTION_IDS.has(section)) {
        return 'laporan';
    }

    return section;
}

type SpkPolesChromeCompleteAction = {
    documentId: number;
    docNo: string | null;
    completeUrl: string;
};

type SpkDetailLayoutProps = {
    production: SpkDetail;
    item: SpkItemDetail;
    navigation: SpkNavigation;
    detailUrl: string;
    publicShareUrl?: string;
    stones?: SpkStoneItem[];
    chains?: SpkChainItem[];
    components?: SpkComponentItem[];
    processes: SpkProcessTab[];
    shrinkReport: SpkShrinkReport;
    craftsmanReport: SpkCraftsmanReportCard[];
    goldReport: SpkGoldReport;
    stoneReport: SpkStoneReport;
    productionControlReport: SpkProductionControlReport;
    activeTab: string;
    onTabChange: (tab: string) => void;
    initialMainSection?: string;
    approval?: SpkApprovalAbilities;
    approvalTimeline?: SpkApprovalTimelineEvent[];
    approvalFooter?: SpkApprovalFooterColumn[];
    polesChromeComplete?: SpkPolesChromeCompleteAction | null;
    receiptEmployeeOptions?: string[];
    chainReceipt?: SpkChainReceiptSummary | null;
    componentReceipt?: SpkComponentReceiptSummary | null;
    spkDiamond?: SpkDiamondSummary | null;
    spkDiamondDocuments?: SpkDiamondDocumentRow[];
    mountedStonesDetail?: SpkMountedStonesDetail;
    barangJadiPluList: SpkBarangJadiPluList;
    children?: ReactNode;
};

function isProductionProcess(process: SpkProcessTab): boolean {
    return (process.placement ?? 'proses-produksi') === 'proses-produksi';
}

export function SpkDetailLayout({
    production,
    item,
    navigation,
    detailUrl,
    publicShareUrl,
    stones = [],
    chains = [],
    components = [],
    processes,
    shrinkReport,
    craftsmanReport,
    goldReport,
    stoneReport,
    productionControlReport,
    activeTab,
    onTabChange,
    initialMainSection = 'informasi-produksi',
    approval,
    approvalTimeline = [],
    approvalFooter,
    polesChromeComplete = null,
    receiptEmployeeOptions = [],
    chainReceipt = null,
    componentReceipt = null,
    spkDiamond = null,
    spkDiamondDocuments = [],
    mountedStonesDetail = {
        pasangBatu: null,
        mounted: [],
        mountedTotals: { pcs: 0, carat: 0 },
    },
    barangJadiPluList,
    children,
}: SpkDetailLayoutProps) {
    const [mainSection, setMainSection] = useState<MainSectionTab>(() =>
        normalizeMainSection(initialMainSection),
    );
    const [barcodeOpen, setBarcodeOpen] = useState(false);
    const [shareOpen, setShareOpen] = useState(false);
    const [deleteOpen, setDeleteOpen] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [productionTypeOpen, setProductionTypeOpen] = useState(false);
    const [completingPolesChrome, setCompletingPolesChrome] = useState(false);
    const workflowStatus = production.workflowStatus;
    const activeStageIndex = workflowStatus?.stageIndex ?? 0;
    const statusStages = workflowStatus?.stages ?? [
        { key: 'draft', label: 'Draft' },
        { key: 'confirmed', label: 'Approved' },
        { key: 'inProgress', label: 'In Progress' },
        { key: 'done', label: 'Done' },
    ];
    const orderPriorityLevel = production.orderPriorityLevel ?? null;
    const orderPriorityLabel = production.orderPriorityLabel?.trim() ?? '';
    const isOverdue = workflowStatus?.isOverdue === true;
    const productionProcesses = processes.filter(isProductionProcess);
    const mainProcesses = processes.filter(
        (process) => !isProductionProcess(process),
    );
    const mainSectionTabs: Array<{ id: MainSectionTab; label: string }> = [
        { id: 'informasi-produksi', label: 'Detail Item' },
        { id: 'batu', label: 'Alokasi & SPK Batu' },
        { id: 'batu-terpasang', label: 'Batu terpasang' },
        { id: 'proses-produksi', label: 'Proses produksi' },
        ...mainProcesses.map((process) => ({
            id: process.key,
            label: process.label,
        })),
        { id: 'barang-jadi', label: 'PLU' },
        { id: 'laporan', label: 'Laporan' },
        { id: 'timeline', label: 'Timeline' },
    ];
    const activeMainProcess =
        mainProcesses.find((process) => process.key === mainSection) ?? null;
    const isInformasiProduksi = mainSection === 'informasi-produksi';
    const isBatuSection = mainSection === 'batu';
    const isBatuTerpasangSection = mainSection === 'batu-terpasang';
    const isBarangJadiSection = mainSection === 'barang-jadi';

    const goTo = (url: string | null): void => {
        if (!url) {
            return;
        }

        router.visit(url);
    };

    const openPrintPreview = (): void => {
        const isApprovedForPrint =
            approval?.status === 'SPKDONE' ||
            approval?.history.some(
                (event) =>
                    event.status === 'SPK010' && event.approve === 'OK',
            ) === true;

        if (!isApprovedForPrint) {
            toast.warning('Setujui SPK terlebih dahulu.');

            return;
        }

        const previewUrl = ProductionController.print.url(
            Number(production.id),
        );
        const previewWindow = window.open(previewUrl, '_blank');

        if (!previewWindow) {
            window.alert(
                'Gagal membuka preview print. Izinkan pop-up untuk situs ini, lalu coba lagi.',
            );
        }
    };

    const openEditForm = (): void => {
        router.visit(spkForm.url(Number(production.id)));
    };

    const closeDetail = (): void => {
        router.visit(navigation.backUrl);
    };

    const handleDelete = (): void => {
        setDeleting(true);
        router.delete(spkDestroy.url(Number(production.id)), {
            onFinish: () => {
                setDeleting(false);
                setDeleteOpen(false);
            },
        });
    };

    const completePolesChrome = (): void => {
        if (!polesChromeComplete?.completeUrl || completingPolesChrome) {
            return;
        }

        setCompletingPolesChrome(true);
        router.post(
            polesChromeComplete.completeUrl,
            { return_to: 'spk' },
            {
                preserveScroll: true,
                onFinish: () => setCompletingPolesChrome(false),
            },
        );
    };

    return (
        <div className="spkDetailStack">
            <div className="spkTopBarCard">
                <div className="spkTopBarMain">
                    <div className="spkTopBarLeft">
                        <div className="spkTopBarLeftInner">
                            {detailUrl !== '' ? (
                                <button
                                    type="button"
                                    className="spkTopBarBarcodeBtn"
                                    aria-label="QR Code"
                                    title="QR Code — klik untuk memperbesar"
                                    onClick={() => setBarcodeOpen(true)}
                                >
                                    <SpkBarcode
                                        value={detailUrl}
                                        label={production.produksiNo}
                                        size={84}
                                        asLink={false}
                                    />
                                </button>
                            ) : null}
                            <div className="spkTopBarLeftContent">
                                <div className="spkDocTitleBlock">
                                    <div className="spkDocTitleRow">
                                        <h1 className="spkDocTitle">
                                            {production.produksiNo}
                                        </h1>
                                        <SpkTypeBadge
                                            type={production.tipeProduksi}
                                        />
                                        {orderPriorityLabel !== '' &&
                                        orderPriorityLevel ? (
                                            <span
                                                className={`spkPriorityLabel spkPriorityLabel--${orderPriorityLevel}`}
                                            >
                                                {orderPriorityLabel}
                                            </span>
                                        ) : null}
                                        {isOverdue ? (
                                            <span className="spkOverdueLabel">
                                                OVERDUE
                                            </span>
                                        ) : null}
                                    </div>
                                </div>

                                <div
                                    className="spkStatusPipeline"
                                    aria-label="Status SPK"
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
                        </div>
                    </div>

                    <div className="spkControlBarRight">
                        <div className="spkRecordPagerGroup">
                            <span className="spkRecordPager">
                                {navigation.position} / {navigation.total}
                            </span>
                            <div className="spkRecordNav">
                                <Button
                                    design="Transparent"
                                    icon={navigationLeftIcon}
                                    tooltip="Previous"
                                    disabled={!navigation.previousUrl}
                                    onClick={() => goTo(navigation.previousUrl)}
                                />
                                <Button
                                    design="Transparent"
                                    icon={navigationRightIcon}
                                    tooltip="Next"
                                    disabled={!navigation.nextUrl}
                                    onClick={() => goTo(navigation.nextUrl)}
                                />
                            </div>
                        </div>

                        <div className="spkHeaderActions">
                            {approval ? (
                                <SpkApprovalActions
                                    productionId={Number(production.id)}
                                    approval={approval}
                                />
                            ) : null}
                            {approval?.canEdit === true &&
                            production.tipeProduksi === 'Stock' ? (
                                <button
                                    type="button"
                                    className="spkHeaderActionBtn spkHeaderActionBtn--brand spkHeaderTextActionBtn"
                                    aria-label="Ubah ke Pesanan"
                                    title="Ubah tipe produksi ke Pesanan"
                                    onClick={() => setProductionTypeOpen(true)}
                                >
                                    <Repeat
                                        size={16}
                                        strokeWidth={2}
                                        className="spkHeaderTextActionBtnLucide"
                                        aria-hidden
                                    />
                                    Ubah ke Pesanan
                                </button>
                            ) : null}
                            {publicShareUrl ? (
                                <SpkWhatsappShareLink
                                    className="spkHeaderActionBtn"
                                    production={production}
                                    item={item}
                                    shareUrl={publicShareUrl}
                                />
                            ) : null}
                            {polesChromeComplete ? (
                                <button
                                    type="button"
                                    className="spkHeaderActionBtn spkHeaderActionBtn--positive spkHeaderTextActionBtn"
                                    disabled={completingPolesChrome}
                                    title={
                                        polesChromeComplete.docNo
                                            ? `Selesaikan ${polesChromeComplete.docNo}`
                                            : 'Selesaikan proses Poles Chrome'
                                    }
                                    onClick={completePolesChrome}
                                >
                                    <Icon
                                        name={acceptIcon}
                                        mode="Decorative"
                                    />
                                    {completingPolesChrome
                                        ? 'Memproses...'
                                        : 'Tandai Selesai'}
                                </button>
                            ) : null}
                            <button
                                type="button"
                                className="spkHeaderActionBtn"
                                aria-label="Print"
                                title="Preview Print"
                                onClick={openPrintPreview}
                            >
                                <Icon name={printIcon} mode="Decorative" />
                            </button>
                            {publicShareUrl ? (
                                <button
                                    type="button"
                                    className="spkHeaderActionBtn"
                                    aria-label="Bagikan tautan"
                                    title="Bagikan tautan publik"
                                    onClick={() => setShareOpen(true)}
                                >
                                    <Icon
                                        name={chainLinkIcon}
                                        mode="Decorative"
                                    />
                                </button>
                            ) : null}
                            <button
                                type="button"
                                className="spkHeaderActionBtn"
                                aria-label="Edit"
                                title="Edit SPK"
                                disabled={approval?.canEdit === false}
                                onClick={openEditForm}
                            >
                                <Icon name={editIcon} mode="Decorative" />
                            </button>
                            {approval?.canDelete ? (
                                <button
                                    type="button"
                                    className="spkHeaderActionBtn spkHeaderActionBtn--danger"
                                    aria-label="Hapus"
                                    title="Hapus SPK"
                                    onClick={() => setDeleteOpen(true)}
                                >
                                    <Icon name={deleteIcon} mode="Decorative" />
                                </button>
                            ) : null}
                            <button
                                type="button"
                                className="spkHeaderActionBtn spkHeaderTextActionBtn"
                                aria-label="Kembali"
                                title="Kembali"
                                onClick={closeDetail}
                            >
                                <Icon name={navBackIcon} mode="Decorative" />
                                Kembali
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <SpkBarcodeDialog
                open={barcodeOpen}
                onOpenChange={setBarcodeOpen}
                value={detailUrl}
                label={production.produksiNo}
            />

            {publicShareUrl ? (
                <SpkShareLinkDialog
                    open={shareOpen}
                    onOpenChange={setShareOpen}
                    shareUrl={publicShareUrl}
                    production={production}
                    item={item}
                />
            ) : null}

            <SpkChangeProductionTypeDialog
                production={production}
                item={item}
                targetSpkType="Pesanan"
                open={productionTypeOpen}
                onOpenChange={setProductionTypeOpen}
                onUpdated={(message) => toast.success(message)}
            />

            <Dialog open={deleteOpen} onOpenChange={setDeleteOpen}>
                <DialogContent className="spkDeleteDialog">
                    <DialogHeader>
                        <DialogTitle>Hapus SPK</DialogTitle>
                        <DialogDescription>
                            SPK {production.produksiNo} akan dihapus dan tidak
                            lagi muncul di daftar SPK.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            design="Transparent"
                            disabled={deleting}
                            onClick={() => setDeleteOpen(false)}
                        >
                            Batal
                        </Button>
                        <Button
                            design="Negative"
                            disabled={deleting}
                            onClick={handleDelete}
                        >
                            Hapus SPK
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <div className="spkDetailBody">
                <div className="spkDetailPageLayout">
                    <div className="spkDetailPageAside">
                        <SpkInformasiProduksiAsideSection
                            production={production}
                            item={item}
                            approvalFooter={approvalFooter}
                        />
                    </div>

                    <section className="spkMainPanel spkMainPanel--detailPage">
                    <div
                        className="spkSectionTabs"
                        role="tablist"
                        aria-label="Konten utama SPK"
                    >
                        {mainSectionTabs.map((tab) => (
                            <button
                                key={tab.id}
                                type="button"
                                role="tab"
                                aria-selected={mainSection === tab.id}
                                className={[
                                    'spkSectionTab',
                                    mainSection === tab.id ? 'is-active' : '',
                                ]
                                    .filter(Boolean)
                                    .join(' ')}
                                onClick={() => setMainSection(tab.id)}
                            >
                                <span className="spkSectionTabLabel">
                                    {tab.label}
                                </span>
                            </button>
                        ))}
                    </div>

                    {isInformasiProduksi ? (
                        <SpkInformasiProduksiPanel
                            production={production}
                            item={item}
                            stones={stones}
                            chains={chains}
                            components={components}
                            receiptEmployeeOptions={receiptEmployeeOptions}
                            chainReceipt={chainReceipt}
                            componentReceipt={componentReceipt}
                        />
                    ) : null}

                    {isBatuSection ? (
                        <SpkBatuPanel
                            production={production}
                            stones={stones}
                            spkDiamond={spkDiamond}
                            spkDiamondDocuments={spkDiamondDocuments}
                        />
                    ) : null}

                    {isBatuTerpasangSection ? (
                        <SpkMountedStonesPanel
                            mountedStonesDetail={mountedStonesDetail}
                        />
                    ) : null}

                    {isBarangJadiSection ? (
                        <SpkBarangJadiPluPanel
                            barangJadiPluList={barangJadiPluList}
                        />
                    ) : null}

                    {mainSection === 'proses-produksi' ? (
                        <div
                            role="tabpanel"
                            aria-label="Proses produksi"
                            className="spkProcessSection"
                        >
                            <div
                                className="spkProcessTabs"
                                role="tablist"
                                aria-label="Proses SPK"
                            >
                                {productionProcesses.map((process) => (
                                    <button
                                        key={process.key}
                                        type="button"
                                        role="tab"
                                        aria-selected={
                                            activeTab === process.key
                                        }
                                        className={[
                                            'spkProcessTab',
                                            activeTab === process.key
                                                ? 'is-active'
                                                : '',
                                        ]
                                            .filter(Boolean)
                                            .join(' ')}
                                        onClick={() =>
                                            onTabChange(process.key)
                                        }
                                    >
                                        {process.label}
                                        {process.recordCount > 0 ? (
                                            <span className="spkProcessTabCount">
                                                {process.recordCount}
                                            </span>
                                        ) : null}
                                    </button>
                                ))}
                            </div>

                            <div
                                className="spkProcessTabPanel"
                                role="tabpanel"
                                aria-label={`Panel ${activeTab}`}
                            >
                                {children}
                            </div>
                        </div>
                    ) : null}

                    {activeMainProcess ? (
                        <div
                            role="tabpanel"
                            aria-label={activeMainProcess.label}
                            className="spkProcessSection"
                        >
                            <div
                                className="spkProcessTabPanel"
                                role="tabpanel"
                                aria-label={activeMainProcess.label}
                            >
                                <SpkProcessPanel
                                    process={activeMainProcess}
                                />
                            </div>
                        </div>
                    ) : null}

                    {mainSection === 'laporan' ? (
                        <div
                            role="tabpanel"
                            aria-label="Laporan"
                            className="spkMainTabPanel spkLaporanPanel"
                        >
                            <SpkShrinkReportTable report={shrinkReport} />
                            <SpkGoldReportTable report={goldReport} />
                            <SpkStoneReportTable report={stoneReport} />
                            <SpkProductionControlReportSection
                                report={productionControlReport}
                            />
                            <SpkCraftsmanReportSection
                                cards={craftsmanReport}
                            />
                        </div>
                    ) : null}

                    {mainSection === 'timeline' ? (
                        <SpkApprovalTimelinePanel events={approvalTimeline} />
                    ) : null}
                    </section>
                </div>
            </div>
        </div>
    );
}

/** @deprecated Use SpkDetailLayout */
export const SpkDetailHeader = SpkDetailLayout;
