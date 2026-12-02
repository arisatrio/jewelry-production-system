import { Head } from '@inertiajs/react';
import { useState } from 'react';
import type { SpkApprovalAbilities } from '@/components/spk/spk-approval-actions';
import type { SpkApprovalTimelineEvent } from '@/components/spk/spk-approval-timeline-panel';
import { SpkDetailLayout } from '@/components/spk/spk-detail-header';
import type { SpkApprovalFooterColumn } from '@/components/spk/spk-informasi-produksi-panel';
import { SpkProcessPanel } from '@/components/spk/spk-process-panel';
import type {
    SpkCraftsmanReportCard,
    SpkDefaultProcessSelection,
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

type SpkPolesChromeCompleteAction = {
    documentId: number;
    docNo: string | null;
    completeUrl: string;
};

type SpkShowProps = {
    production: SpkDetail;
    item: SpkItemDetail;
    stones: SpkStoneItem[];
    chains: SpkChainItem[];
    components: SpkComponentItem[];
    processes: SpkProcessTab[];
    defaultProcessSelection: SpkDefaultProcessSelection;
    shrinkReport: SpkShrinkReport;
    craftsmanReport: SpkCraftsmanReportCard[];
    goldReport: SpkGoldReport;
    stoneReport: SpkStoneReport;
    productionControlReport: SpkProductionControlReport;
    navigation: SpkNavigation;
    detailUrl: string;
    publicShareUrl: string;
    approval: SpkApprovalAbilities;
    approvalTimeline: SpkApprovalTimelineEvent[];
    approvalFooter: SpkApprovalFooterColumn[];
    polesChromeComplete: SpkPolesChromeCompleteAction | null;
    receiptEmployeeOptions: string[];
    chainReceipt: SpkChainReceiptSummary | null;
    componentReceipt: SpkComponentReceiptSummary | null;
    spkDiamond: SpkDiamondSummary | null;
    spkDiamondDocuments: SpkDiamondDocumentRow[];
    mountedStonesDetail: SpkMountedStonesDetail;
    barangJadiPluList: SpkBarangJadiPluList;
};

export default function SpkShow({
    production,
    item,
    stones,
    chains,
    components,
    processes,
    defaultProcessSelection,
    shrinkReport,
    craftsmanReport,
    goldReport,
    stoneReport,
    productionControlReport,
    navigation,
    detailUrl,
    publicShareUrl,
    approval,
    approvalTimeline,
    approvalFooter,
    polesChromeComplete,
    receiptEmployeeOptions,
    chainReceipt,
    componentReceipt,
    spkDiamond,
    spkDiamondDocuments,
    mountedStonesDetail,
    barangJadiPluList,
}: SpkShowProps) {
    const productionProcesses = processes.filter(
        (process) =>
            (process.placement ?? 'proses-produksi') === 'proses-produksi',
    );
    const [activeTab, setActiveTab] = useState(
        defaultProcessSelection.processKey ||
            productionProcesses[0]?.key ||
            'JewelCAD',
    );

    const activeProcess =
        productionProcesses.find((process) => process.key === activeTab) ??
        productionProcesses[0] ??
        null;

    return (
        <>
            <Head title={`SPK ${production.produksiNo}`} />
            <div className="spkDetailShell">
                <SpkDetailLayout
                    production={production}
                    item={item}
                    navigation={navigation}
                    detailUrl={detailUrl}
                    publicShareUrl={publicShareUrl}
                    stones={stones}
                    chains={chains}
                    components={components}
                    processes={processes}
                    shrinkReport={shrinkReport}
                    craftsmanReport={craftsmanReport}
                    goldReport={goldReport}
                    stoneReport={stoneReport}
                    productionControlReport={productionControlReport}
                    activeTab={activeTab}
                    onTabChange={setActiveTab}
                    initialMainSection={defaultProcessSelection.mainSection}
                    approval={approval}
                    approvalTimeline={approvalTimeline}
                    approvalFooter={approvalFooter}
                    polesChromeComplete={polesChromeComplete}
                    receiptEmployeeOptions={receiptEmployeeOptions}
                    chainReceipt={chainReceipt}
                    componentReceipt={componentReceipt}
                    spkDiamond={spkDiamond}
                    spkDiamondDocuments={spkDiamondDocuments}
                    mountedStonesDetail={mountedStonesDetail}
                    barangJadiPluList={barangJadiPluList}
                >
                    {activeProcess ? (
                        <SpkProcessPanel process={activeProcess} />
                    ) : null}
                </SpkDetailLayout>
            </div>
        </>
    );
}

SpkShow.layout = {
    activeMenu: 'SPK',
    pageTitle: 'Detail SPK',
};
