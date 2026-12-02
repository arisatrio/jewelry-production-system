export type SpkStatus =
    | 'Approved'
    | 'Menunggu Approval'
    | 'Draft'
    | 'In Progress'
    | 'DONE (Rangka)'
    | 'DONE (Barang Jadi)'
    | 'Done'
    | 'Pengajuan Approval'
    | (string & {});

export type SpkRow = {
    id: string;
    produksiNo: string;
    tipeProduksi: string;
    customer: string;
    item: string;
    typeSkuLabel?: string | null;
    itemDescription?: string | null;
    description: string;
    skuAssigned?: boolean;
    itemId: string | null;
    orderDate: string;
    createdDate: string;
    workEstimated?: number | string;
    estimatedDelivery: string;
    status: SpkStatus;
    prosesTerakhir: string;
    prosesTerakhirDate: string;
    prosesTerakhirDisplay?: string | null;
    prosesTerakhirCompleted?: boolean | null;
    location?: string | null;
    plu?: string | null;
};

export type SpkIndexRow = SpkRow & {
    rowId: number;
    orderReference: string | null;
    requestStockNo?: string | null;
    requestStockDrkNo?: string | null;
    paymentStatus: 'Lunas' | 'Belum Lunas' | null;
    orderType: string | null;
    skuCode: string | null;
    typeCode: string | null;
    productItemName: string | null;
    spkImageUrl: string | null;
    fotoBrjImageUrl?: string | null;
    targetDaysLeft: number | null;
    createdBy: string | null;
    componentStatus: string | null;
    stoneIndexStatus: SpkStoneIndexStatus | null;
    fakturBarangJadiIssued?: boolean;
    fakturBarangJadiStatus?: 'created' | 'sent' | 'received' | null;
};

export type SpkStoneIndexAllocationStatus =
    | SpkStoneAllocationStatus
    | 'ordered'
    | 'partial';

export type SpkStoneIndexStatus = {
    stock: SpkStoneStock | null;
    allocation: {
        status: SpkStoneIndexAllocationStatus;
        label: string;
        allocatedPcs: number;
    };
    spkDiamondDocNo?: string | null;
};

export type SpkWorkflowStatusKey =
    | 'draft'
    | 'confirmed'
    | 'inProgress'
    | 'done'
    | 'doneRangka'
    | 'doneBarangJadi';

export type SpkWorkflowStatus = {
    key: SpkWorkflowStatusKey;
    label: string;
    stageIndex: number;
    isOverdue: boolean;
    stages: Array<{
        key: SpkWorkflowStatusKey;
        label: string;
    }>;
};

export type SpkDetail = SpkRow & {
    requestOrderNo: string;
    requestStockNo?: string | null;
    requestStockDrkNo?: string | null;
    requestOrderLabel?: string;
    paymentStatus?: 'Lunas' | 'Belum Lunas' | null;
    salesName?: string | null;
    pesananHeading?: string;
    requestOrderCreatedDate?: string;
    refSpkNo: string;
    refSpkId?: number | null;
    rowId?: number;
    skuId?: number | null;
    description: string;
    qty: number | string;
    goldWeight: string | number;
    goldColor: string;
    goldContent: string;
    priority: string;
    orderPriorityLevel?: 'high' | 'medium' | 'low' | null;
    orderPriorityLabel?: string | null;
    statusOrder: string;
    notes: string;
    frameId: string;
    fileName: string;
    lastWeight: string | number;
    emasWeight: string | number;
    finishedGoodsWeight: string | number;
    receivedByProductionDate?: string;
    createdDate: string;
    createdBy: string;
    modifiedDate: string;
    modifiedBy: string;
    workflowStatus: SpkWorkflowStatus;
    stoneIndexStatus?: SpkStoneIndexStatus | null;
    fakturBarangJadiDelivery?: SpkFakturBarangJadiDelivery | null;
};

export type SpkFakturBarangJadiDelivery = {
    receiptId: number;
    tanggal: string;
    docNo: string;
    showUrl: string;
    printUrl: string;
};

export type SpkItemDetail = {
    id: string | null;
    name: string;
    typeCode?: string;
    productItemName?: string;
    skuCode?: string;
    statusOrderLabel?: string;
    itemType?: string;
    itemVariance?: string;
    qty: number | string;
    diameter: string;
    dimensi: string;
    ringSize: string;
    diameterLengthRingSize: string;
    goldWeight: string;
    masterGoldWeight?: string | null;
    goldColor: string;
    jwcad3d: string;
    description: string;
    imageUrl: string | null;
    finishingType: string;
};

export type SpkNavigation = {
    position: number;
    total: number;
    previousUrl: string | null;
    nextUrl: string | null;
    backUrl: string;
};

export type SpkStoneStock = {
    source: 'dossier' | 'micro';
    status: 'available' | 'unavailable';
    requiredPcs: number;
    availablePcs: number;
    note: string | null;
};

export type SpkStoneAllocationStatus =
    | 'not_allocated'
    | 'ordering'
    | 'shipping'
    | 'allocated'
    | 'installed';

export type SpkStoneFulfillmentAction = 'mark_ordering';

export type SpkStoneAllocation = {
    status: SpkStoneAllocationStatus;
    label: string;
    allocatedPcs: number;
    nextAction?: SpkStoneFulfillmentAction | null;
    nextActionLabel?: string | null;
};

export type SpkMsChainOption = {
    value: string;
    label: string;
    category: string;
    item: string;
    size: string;
};

export type SpkChainStock = {
    status: 'available' | 'unavailable';
    requiredUnits: number;
    availableUnits: number;
    balanceLength: string | null;
    note: string | null;
};

export type SpkChainFulfillmentStatus =
    | 'not_allocated'
    | 'allocated'
    | 'sent_to_workshop'
    | 'received_by_workshop'
    | 'installed'
    | 'unlinked';

export type SpkChainFulfillmentAction =
    | 'allocate'
    | 'send_to_workshop'
    | 'receive_workshop'
    | 'mark_installed';

export type SpkChainAllocation = {
    status: SpkChainFulfillmentStatus;
    label: string;
    allocatedUnits: number;
    nextAction: SpkChainFulfillmentAction | null;
    nextActionLabel: string | null;
};

export type SpkChainIssuedUnit = {
    id: number;
    unitNo: string | null;
    name: string;
    color: string;
    size: string;
    chainLength: string;
    weight: string | null;
    allocatedDate: string | null;
    allocatedBy: string | null;
};

export type SpkChainWorkshopReceived = {
    at: string | null;
    by: string | null;
};

export type SpkChainReceiptSummary = {
    docNo: string;
    printUrl: string;
};

export type SpkComponentReceiptSummary = SpkChainReceiptSummary;

export type SpkDiamondSummary = {
    docNo: string;
    tanggal: string;
    spkRowId: number;
};

export type SpkDiamondDocumentRow = {
    id: number;
    docNo: string;
    tanggal: string;
    lineCount: number;
    spkProduksiNo: string | null;
    createdBy: string | null;
    createdDate: string | null;
};

export type SpkMountedStoneRow = {
    kode: string;
    shape: string;
    pcs: number | string | null;
    crt: string | null;
    size: string;
};

export type SpkBarangJadiPluRow = {
    plu: string;
    productionSpkType: string | null;
    isCurrentSpkPlu: boolean;
    deliveryDate: string | null;
    inventoryInputDate: string | null;
};

export type SpkBarangJadiPluList = {
    spkNo: string;
    inventoryAvailable: boolean;
    rows: SpkBarangJadiPluRow[];
};

export type SpkMountedStonesDetail = {
    pasangBatu: {
        id: number;
        docNo: string;
        showUrl: string;
        statusLabel: string;
    } | null;
    mounted: SpkMountedStoneRow[];
    mountedTotals: {
        pcs: number;
        carat: number;
    };
};

export type SpkChainItem = {
    id: string;
    chainId?: string;
    category: string;
    item: string;
    color: string;
    size: string;
    stock?: SpkChainStock | null;
    allocation?: SpkChainAllocation | null;
    issuedUnit?: SpkChainIssuedUnit | null;
    workshopReceived?: SpkChainWorkshopReceived | null;
};

export type SpkComponentStock = {
    status: 'available' | 'unavailable';
    requiredUnits: number;
    availableUnits: number;
    balanceLength: string | null;
    note: string | null;
};

export type SpkComponentFulfillmentStatus =
    | 'not_allocated'
    | 'allocated'
    | 'sent_to_workshop'
    | 'received_by_workshop'
    | 'installed'
    | 'unlinked';

export type SpkComponentFulfillmentAction =
    | 'allocate'
    | 'send_to_workshop'
    | 'receive_workshop'
    | 'mark_installed';

export type SpkComponentAllocation = {
    status: SpkComponentFulfillmentStatus;
    label: string;
    allocatedUnits: number;
    nextAction: SpkComponentFulfillmentAction | null;
    nextActionLabel: string | null;
};

export type SpkComponentIssuedUnit = {
    id: number;
    unitNo: string | null;
    name: string;
    color: string;
    size: string;
    componentSize: string;
    weight: string | null;
    allocatedDate: string | null;
    allocatedBy: string | null;
};

export type SpkComponentWorkshopReceived = {
    at: string | null;
    by: string | null;
};

export type SpkMsComponentOption = {
    value: string;
    label: string;
    category: string;
    item: string;
    size: string;
};

export type SpkComponentItem = {
    id: string;
    componentId?: string;
    category: string;
    item: string;
    color: string;
    size: string;
    stock?: SpkComponentStock | null;
    allocation?: SpkComponentAllocation | null;
    issuedUnit?: SpkComponentIssuedUnit | null;
    workshopReceived?: SpkComponentWorkshopReceived | null;
};

export type SpkStoneAllocatedItem = {
    id: number;
    source: string;
    sourceLabel: string;
    label: string;
    code: string;
    shape: string;
    displayId: string | null;
    certificate: string | null;
    diamondType: string | null;
    color: string | null;
    diamondId: number | null;
    msStoneId: number | null;
    reservedPcs: string;
    reservedCrt: string | null;
    spkNo: string | null;
    allocatedDate: string | null;
    allocatedBy: string | null;
};

export type SpkStoneItem = {
    id: string;
    positionId?: string;
    positionName?: string;
    shape: string;
    shapeCode: string;
    shapeName: string;
    pcs: number;
    carat: string | number;
    caratPerPcs: string;
    totalCarat: string;
    size: string | number;
    stock?: SpkStoneStock | null;
    allocation?: SpkStoneAllocation | null;
    allocatedItems?: SpkStoneAllocatedItem[];
    master?: {
        positionName?: string | null;
        shapeName?: string | null;
        shapeId?: string | null;
        size?: string | null;
        caratPerPcs?: string | null;
        pcs?: string | number | null;
    } | null;
};

export type SpkProcessSource = {
    table: string;
    recordCount: number;
    records: Array<Record<string, unknown>>;
};

export type SpkProcessTab = {
    key: string;
    label: string;
    tables: string[];
    placement: 'proses-produksi' | 'main';
    recordCount: number;
    sources: SpkProcessSource[];
};

export type SpkDefaultProcessSelection = {
    mainSection: string;
    processKey: string;
};

export type SpkShrinkReportRow = {
    no: number;
    process: string;
    setorDate: string;
    receivedDate: string;
    startWeight: string | null;
    endWeight: string | null;
    shrink: string | null;
    shrinkPercent: string | null;
    tolerance: string | null;
    toleranceStatus: 'OK' | 'NOK' | null;
};

export type SpkShrinkGoldMaterial = {
    no: number;
    name: string;
    type: string;
    weight: string;
    notes: string | null;
};

export type SpkShrinkReport = {
    rows: SpkShrinkReportRow[];
    planningWeight: string | null;
    startWeight: string | null;
    endWeight: string | null;
    finishedGoodsWithStone: string | null;
    stoneWeight: string | null;
    goldIssued: string | null;
    goldReturned: string | null;
    goldUsed: string | null;
    goldMaterials: SpkShrinkGoldMaterial[];
    totalShrink: string;
    totalShrinkPercent: string | null;
    totalLost: string | null;
    totalLostPercent: string | null;
    totalLabel: string;
};

export type SpkGoldReport = {
    issued: string | null;
    returned: string | null;
    used: string | null;
    difference: string | null;
    materials: SpkShrinkGoldMaterial[];
    totalLabel: string;
};

export type SpkStoneReportRow = {
    no: number;
    stone: string;
    pcsStart: number | null;
    pcsEnd: number | null;
    startCrt: string | null;
    endCrt: string | null;
    difference: string | null;
};

export type SpkStoneReport = {
    rows: SpkStoneReportRow[];
    totalStartCrt: string | null;
    totalEndCrt: string | null;
    totalDifference: string | null;
    totalLabel: string;
};

export type SpkProductionControlIdle = {
    no: number;
    fromProcess: string;
    toProcess: string;
    fromDate: string | null;
    toDate: string | null;
    idleLabel: string | null;
    idleMinutes: number | null;
};

export type SpkProductionControlReport = {
    leadTime: {
        startDate: string | null;
        endDate: string | null;
        durationLabel: string | null;
        durationDays: number | null;
        estimatedDays: number | null;
        varianceDays: number | null;
        varianceLabel: string | null;
    };
    idleTimes: SpkProductionControlIdle[];
    yieldPlanning: {
        planningWeight: string | null;
        endWeight: string | null;
        yieldPercent: string | null;
        goldUsed: string | null;
        goldYieldPercent: string | null;
    };
};

export type SpkCraftsmanReportCard = {
    no: number;
    craftsmanId: number | null;
    craftsmanName: string;
    process: string;
    workDuration: string | null;
    workDurationMinutes: number | null;
    sentAt: string | null;
    receivedAt: string | null;
    shrink: string | null;
};
