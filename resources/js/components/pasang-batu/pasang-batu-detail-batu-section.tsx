import { Link } from '@inertiajs/react';
import { Text } from '@ui5/webcomponents-react/Text';
import {
    SpkDiamondDetailCertificateLink,
    SpkDiamondDetailStoneLabelLink,
    type SpkDiamondDetailStoneRow,
} from '@/components/spk/spk-stone-allocated-display-cells';
import { formatDecimal3Id } from '@/components/spk/spk-stone-decimal-format';
import {
    displayCrt,
    displayCell,
    displayStoneWithNotes,
    type PasangBatuStones,
} from '@/components/pasang-batu/pasang-batu-stone-tables';

export type PasangBatuSpkRequirementRow = {
    positionName: string;
    shapeName: string;
    size: string;
    caratPerPcs: string;
    pcs: number;
    totalCarat: string;
};

export type PasangBatuSpkDiamondItem = SpkDiamondDetailStoneRow & {
    positionName: string;
};

export type PasangBatuSpkDiamondPanel = {
    id: number;
    docNo: string;
    showUrl: string;
    items: PasangBatuSpkDiamondItem[];
    totals: {
        pcs: number;
        carat: number;
    };
};

export type PasangBatuMountedDetailRow = {
    kode: string;
    shape: string;
    pcs: number | string | null;
    crt: number | string | null;
    size: string;
};

export type PasangBatuBatuDetail = {
    spkRequirements: PasangBatuSpkRequirementRow[];
    spkRequirementsTotals: {
        pcs: number;
        carat: number;
    };
    spkDiamond: PasangBatuSpkDiamondPanel | null;
    mounted: PasangBatuMountedDetailRow[];
    mountedTotals: {
        pcs: number;
        carat: number;
    };
};

function formatTotalCarat(value: number): string {
    return value.toLocaleString('id-ID', {
        minimumFractionDigits: 3,
        maximumFractionDigits: 3,
    });
}

function emptyState(message: string) {
    return (
        <div className="spkStoneEmpty">
            <Text>{message}</Text>
        </div>
    );
}

function PasangBatuBatuSubsectionTitle({ title }: { title: string }) {
    return (
        <h3 className="spkShowSectionTitle spkPasangBatuBatuSubsectionTitle">
            {title}
        </h3>
    );
}

function PasangBatuSpkDiamondDocLink({
    spkDiamond,
}: {
    spkDiamond: PasangBatuSpkDiamondPanel | null;
}) {
    if (spkDiamond === null) {
        return null;
    }

    return (
        <p className="spkPasangBatuDetailBatuDocLink">
            <Text>SPK Diamond: </Text>
            <Link href={spkDiamond.showUrl} className="spkProduksiLink">
                {spkDiamond.docNo}
            </Link>
        </p>
    );
}

type MicroMovementRow = PasangBatuStones['setting'][number];

function parsePcsTotal(
    rows: Array<{ pcs: number | string | null }>,
): number {
    let total = 0;

    for (const row of rows) {
        const parsed = Number(String(row.pcs ?? '').replace(',', '.'));

        if (Number.isFinite(parsed)) {
            total += parsed;
        }
    }

    return total;
}

function parseCrtTotal(
    rows: Array<{ crt: number | string | null }>,
): number {
    let total = 0;

    for (const row of rows) {
        const parsed = Number(String(row.crt ?? '').replace(',', '.'));

        if (Number.isFinite(parsed)) {
            total += parsed;
        }
    }

    return total;
}

/** Satu tabel gabungan bila ada dossier dan baris terpasang (tidak harus jumlah baris sama). */
export function canPairDossierRows(
    diamonds: PasangBatuStones['diamonds'],
    mounted: PasangBatuMountedDetailRow[],
): boolean {
    return diamonds.length > 0 && mounted.length > 0;
}

export function mountedTotalsFromStoneRows(
    mounted: PasangBatuMountedDetailRow[],
): PasangBatuBatuDetail['mountedTotals'] {
    return {
        pcs: parsePcsTotal(mounted),
        carat: parseCrtTotal(mounted),
    };
}

function PasangBatuMicroMovementSection({
    title,
    rows,
}: {
    title: string;
    rows: MicroMovementRow[];
}) {
    const totalPcs = parsePcsTotal(rows);
    const totalCrt = parseCrtTotal(rows);

    return (
        <section className="spkShowSection spkBatuPanelSection">
            <PasangBatuBatuSubsectionTitle title={title} />
            <div className="spkStoneTableWrap">
                <table className="spkStoneTable spkStoneAllocatedFlatTable">
                    <thead>
                        <tr>
                            <th>Batu</th>
                            <th>Pcs</th>
                            <th>Crt</th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.length === 0 ? (
                            <tr>
                                <td colSpan={3}>
                                    {emptyState(`Belum ada data pada ${title}.`)}
                                </td>
                            </tr>
                        ) : (
                            rows.map((row, index) => (
                                <tr key={`${title}-${index}`}>
                                    <td>
                                        {displayStoneWithNotes(
                                            row.batu,
                                            row.notes,
                                        )}
                                    </td>
                                    <td className="tabular-nums">
                                        {displayCell(row.pcs)}
                                    </td>
                                    <td className="tabular-nums">
                                        {displayCrt(row.crt)}
                                    </td>
                                </tr>
                            ))
                        )}
                    </tbody>
                    <tfoot>
                        <tr className="spkStoneTableTotal spkStoneTableTotal--allocated">
                            <td>Total</td>
                            <td className="spkStoneTableTotalValue">
                                {totalPcs.toLocaleString('id-ID')}
                            </td>
                            <td className="spkStoneTableTotalValue">
                                {formatTotalCarat(totalCrt)}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>
    );
}

function PasangBatuPairedDossierSection({
    spkDiamond,
    diamonds,
    mounted,
}: {
    spkDiamond: PasangBatuSpkDiamondPanel | null;
    diamonds: PasangBatuStones['diamonds'];
    mounted: PasangBatuMountedDetailRow[];
}) {
    const totalPcs = parsePcsTotal(mounted);
    let totalCrt = 0;

    for (const row of mounted) {
        const parsed = Number(String(row.crt ?? '').replace(',', '.'));

        if (Number.isFinite(parsed)) {
            totalCrt += parsed;
        }
    }

    const hasRows = diamonds.length > 0 || mounted.length > 0;

    return (
        <section className="spkShowSection spkBatuPanelSection">
            <PasangBatuBatuSubsectionTitle title="Batu Terpasang" />
            <PasangBatuSpkDiamondDocLink spkDiamond={spkDiamond} />
            <div className="spkStoneTableWrap">
                <table className="spkStoneTable spkStoneAllocatedFlatTable">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Kode</th>
                            <th>Sertifikat</th>
                            <th>Tipe</th>
                            <th>Bentuk</th>
                            <th>Crt</th>
                            <th>Pcs terpasang</th>
                            <th>Ukuran</th>
                        </tr>
                    </thead>
                    <tbody>
                        {!hasRows ? (
                            <tr>
                                <td colSpan={8}>
                                    {emptyState(
                                        'Belum ada batu terpasang pada dokumen ini.',
                                    )}
                                </td>
                            </tr>
                        ) : (
                            mounted.map((mountedRow, index) => {
                                const diamond = diamonds[index] ?? null;
                                const isDossier = diamond !== null;

                                return (
                                    <tr
                                        key={`mounted-${index}-${mountedRow.kode}`}
                                    >
                                        <td className="tabular-nums">
                                            {index + 1}
                                        </td>
                                        <td>
                                            {displayCell(
                                                isDossier
                                                    ? diamond.kode
                                                    : mountedRow.kode,
                                            )}
                                        </td>
                                        <td>
                                            {isDossier
                                                ? displayCell(diamond.sertifikat)
                                                : '—'}
                                        </td>
                                        <td>
                                            {isDossier
                                                ? displayCell(diamond.diamond)
                                                : 'Mikro'}
                                        </td>
                                        <td>
                                            {displayCell(
                                                isDossier
                                                    ? diamond.bentuk ||
                                                          mountedRow.shape
                                                    : mountedRow.shape,
                                            )}
                                        </td>
                                        <td className="tabular-nums">
                                            {displayCrt(
                                                mountedRow.crt ??
                                                    diamond?.crt,
                                            )}
                                        </td>
                                        <td className="tabular-nums">
                                            {displayCell(mountedRow.pcs)}
                                        </td>
                                        <td className="tabular-nums">
                                            {displayCell(mountedRow.size)}
                                        </td>
                                    </tr>
                                );
                            })
                        )}
                    </tbody>
                    <tfoot>
                        <tr className="spkStoneTableTotal spkStoneTableTotal--allocated">
                            <td colSpan={6}>Total terpasang</td>
                            <td className="spkStoneTableTotalValue">
                                {totalPcs.toLocaleString('id-ID')}
                            </td>
                            <td className="spkStoneTableTotalValue">
                                {formatTotalCarat(totalCrt)}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>
    );
}

function PasangBatuDiamondDossierSection({
    diamonds,
}: {
    diamonds: PasangBatuStones['diamonds'];
}) {
    let totalCrt = 0;

    for (const row of diamonds) {
        const parsed = Number(String(row.crt ?? '').replace(',', '.'));

        if (Number.isFinite(parsed)) {
            totalCrt += parsed;
        }
    }

    return (
        <section className="spkShowSection spkBatuPanelSection">
            <PasangBatuBatuSubsectionTitle title="Batu Terpasang" />
            <div className="spkStoneTableWrap">
                <table className="spkStoneTable spkStoneAllocatedFlatTable">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Tipe</th>
                            <th>Bentuk</th>
                            <th>Sertifikat</th>
                            <th>Crt</th>
                        </tr>
                    </thead>
                    <tbody>
                        {diamonds.length === 0 ? (
                            <tr>
                                <td colSpan={5}>
                                    {emptyState(
                                        'Belum ada batu terpasang pada dokumen ini.',
                                    )}
                                </td>
                            </tr>
                        ) : (
                            diamonds.map((row, index) => (
                                <tr key={`diamond-${index}-${row.kode}`}>
                                    <td>{displayCell(row.kode)}</td>
                                    <td>{displayCell(row.diamond)}</td>
                                    <td>{displayCell(row.bentuk)}</td>
                                    <td>{displayCell(row.sertifikat)}</td>
                                    <td className="tabular-nums">
                                        {displayCrt(row.crt)}
                                    </td>
                                </tr>
                            ))
                        )}
                    </tbody>
                    <tfoot>
                        <tr className="spkStoneTableTotal spkStoneTableTotal--allocated">
                            <td colSpan={4}>Total</td>
                            <td className="spkStoneTableTotalValue">
                                {formatTotalCarat(totalCrt)}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>
    );
}

export function PasangBatuMountedStonesSection({
    mounted,
    mountedTotals,
    emptyMessage = 'Belum ada batu terpasang pada dokumen ini.',
}: {
    mounted: PasangBatuMountedDetailRow[];
    mountedTotals: PasangBatuBatuDetail['mountedTotals'];
    emptyMessage?: string;
}) {
    return (
        <section className="spkShowSection spkBatuPanelSection">
            <PasangBatuBatuSubsectionTitle title="Batu Terpasang" />
            <div className="spkStoneTableWrap">
                <table className="spkStoneTable spkStoneAllocatedFlatTable">
                    <thead>
                        <tr>
                            <th>Kode / Nama batu</th>
                            <th>Bentuk</th>
                            <th>Jumlah butir (pcs)</th>
                            <th>Total CRT</th>
                            <th>Size</th>
                        </tr>
                    </thead>
                    <tbody>
                        {mounted.length === 0 ? (
                            <tr>
                                <td colSpan={5}>
                                    {emptyState(emptyMessage)}
                                </td>
                            </tr>
                        ) : (
                            mounted.map((row, index) => (
                                <tr key={`mounted-${row.kode}-${index}`}>
                                    <td>{displayCell(row.kode)}</td>
                                    <td>{displayCell(row.shape)}</td>
                                    <td className="tabular-nums">
                                        {displayCell(row.pcs)}
                                    </td>
                                    <td className="tabular-nums">
                                        {displayCrt(row.crt)}
                                    </td>
                                    <td className="tabular-nums">
                                        {displayCell(row.size)}
                                    </td>
                                </tr>
                            ))
                        )}
                    </tbody>
                    {mounted.length > 0 ? (
                        <tfoot>
                            <tr className="spkStoneTableTotal spkStoneTableTotal--allocated">
                                <td colSpan={2}>Total terpasang</td>
                                <td className="spkStoneTableTotalValue">
                                    {mountedTotals.pcs.toLocaleString('id-ID')}
                                </td>
                                <td className="spkStoneTableTotalValue">
                                    {formatTotalCarat(mountedTotals.carat)}
                                </td>
                                <td />
                            </tr>
                        </tfoot>
                    ) : null}
                </table>
            </div>
        </section>
    );
}

export type PasangBatuDetailBatuTab =
    | 'terpasang'
    | 'kebutuhan'
    | 'retur';

export function PasangBatuDetailBatuSection({
    tab,
    batuDetail,
    stones,
}: {
    tab: PasangBatuDetailBatuTab;
    batuDetail: PasangBatuBatuDetail;
    stones: PasangBatuStones;
}) {
    const {
        spkRequirements,
        spkRequirementsTotals,
        spkDiamond,
        mountedTotals,
    } = batuDetail;
    const mountedDisplayRows = stones.mounted;

    const terpasangPanel =
        tab === 'terpasang' ? (
            <PasangBatuPairedDossierSection
                spkDiamond={spkDiamond}
                diamonds={stones.diamonds}
                mounted={mountedDisplayRows}
            />
        ) : null;

    const kebutuhanPanel =
        tab === 'kebutuhan' ? (
            <>
            <section className="spkShowSection spkBatuPanelSection">
                <PasangBatuBatuSubsectionTitle title="Kebutuhan Batu (SKU)" />
                <div className="spkStoneTableWrap">
                    <table className="spkStoneTable spkStoneTable--withStatus">
                        <thead>
                            <tr>
                                <th>Posisi</th>
                                <th>Bentuk</th>
                                <th>Diameter / Dimensi PxL (mm)</th>
                                <th>CRT per Butir</th>
                                <th>Jumlah Butir (pcs)</th>
                                <th>Total CRT</th>
                            </tr>
                        </thead>
                        <tbody>
                            {spkRequirements.length === 0 ? (
                                <tr>
                                    <td colSpan={6}>
                                        {emptyState(
                                            'Belum ada kebutuhan batu untuk SKU ini.',
                                        )}
                                    </td>
                                </tr>
                            ) : (
                                spkRequirements.map((row, index) => (
                                    <tr
                                        key={`spk-req-${index}-${row.positionName}-${row.shapeName}`}
                                    >
                                        <td>{displayCell(row.positionName)}</td>
                                        <td>{displayCell(row.shapeName)}</td>
                                        <td>{displayCell(row.size)}</td>
                                        <td className="tabular-nums">
                                            {formatDecimal3Id(row.caratPerPcs)}
                                        </td>
                                        <td className="tabular-nums">
                                            {displayCell(row.pcs)}
                                        </td>
                                        <td className="tabular-nums">
                                            {formatDecimal3Id(row.totalCarat)}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                        <tfoot>
                                <tr className="spkStoneTableTotal spkStoneTableTotal--allocated">
                                    <td colSpan={4}>Total kebutuhan</td>
                                    <td className="spkStoneTableTotalValue">
                                        {spkRequirementsTotals.pcs.toLocaleString(
                                            'id-ID',
                                        )}
                                    </td>
                                    <td className="spkStoneTableTotalValue">
                                        {formatTotalCarat(
                                            spkRequirementsTotals.carat,
                                        )}
                                    </td>
                                </tr>
                        </tfoot>
                    </table>
                </div>
            </section>

            <section className="spkShowSection spkBatuPanelSection">
                <PasangBatuBatuSubsectionTitle title="SPK Diamond" />
                <PasangBatuSpkDiamondDocLink spkDiamond={spkDiamond} />
                <div className="spkStoneTableWrap">
                            <table className="spkStoneTable spkStoneAllocatedFlatTable">
                                <thead>
                                    <tr>
                                        <th>Tipe</th>
                                        <th>No. sertifikat</th>
                                        <th>Bentuk</th>
                                        <th>Nama/Kode batu</th>
                                        <th>CRT per butir</th>
                                        <th>Jumlah butir (pcs)</th>
                                        <th>Total CRT</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {spkDiamond === null ||
                                    spkDiamond.items.length === 0 ? (
                                        <tr>
                                            <td colSpan={7}>
                                                {emptyState(
                                                    spkDiamond === null
                                                        ? 'Belum ada dokumen SPK Diamond terkait.'
                                                        : 'Tidak ada baris batu pada dokumen SPK Diamond.',
                                                )}
                                            </td>
                                        </tr>
                                    ) : (
                                        spkDiamond.items.map((item, index) => (
                                            <tr
                                                key={`spk-diamond-${item.sourceLabel}-${index}`}
                                            >
                                                <td>{item.sourceLabel}</td>
                                                <td>
                                                    <SpkDiamondDetailCertificateLink
                                                        certificate={
                                                            item.certificate
                                                        }
                                                    />
                                                </td>
                                                <td>{displayCell(item.shape)}</td>
                                                <td>
                                                    <SpkDiamondDetailStoneLabelLink
                                                        row={item}
                                                    />
                                                </td>
                                                <td className="tabular-nums">
                                                    {item.crtPerPcs !== null
                                                        ? formatDecimal3Id(
                                                              item.crtPerPcs,
                                                          )
                                                        : '—'}
                                                </td>
                                                <td className="tabular-nums">
                                                    {displayCell(
                                                        item.reservedPcs,
                                                    )}
                                                </td>
                                                <td className="tabular-nums">
                                                    {formatDecimal3Id(
                                                        item.reservedCrt,
                                                    )}
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                                <tfoot>
                                    <tr className="spkStoneTableTotal spkStoneTableTotal--allocated">
                                        <td colSpan={5}>
                                            Total batu dialokasikan
                                        </td>
                                        <td className="spkStoneTableTotalValue">
                                            {(
                                                spkDiamond?.totals.pcs ?? 0
                                            ).toLocaleString('id-ID')}
                                        </td>
                                        <td className="spkStoneTableTotalValue">
                                            {formatTotalCarat(
                                                spkDiamond?.totals.carat ?? 0,
                                            )}
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                </div>
            </section>
            </>
        ) : null;

    const returPanel =
        tab === 'retur' ? (
            <PasangBatuMicroMovementSection
                title="Retur batu"
                rows={stones.return}
            />
        ) : null;

    return (
        <div className="spkPasangBatuDetailBatuStack">
            {terpasangPanel}
            {kebutuhanPanel}
            {returPanel}
        </div>
    );
}
