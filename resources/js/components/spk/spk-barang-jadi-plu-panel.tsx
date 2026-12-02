import type { SpkBarangJadiPluList } from '@/components/spk/types';

type SpkBarangJadiPluPanelProps = {
    barangJadiPluList: SpkBarangJadiPluList;
};

function displayDate(value: string | null | undefined): string {
    const text = value?.trim() ?? '';

    return text !== '' ? text : '—';
}

export function SpkBarangJadiPluPanel({
    barangJadiPluList,
}: SpkBarangJadiPluPanelProps) {
    const { spkNo, rows } = barangJadiPluList;

    return (
        <div
            role="tabpanel"
            aria-label="PLU"
            className="spkInformasiProduksiBody spkMainTabPanel"
        >
            <div className="spkItemStoneSection">
                <p className="text-muted-foreground mb-4 text-sm">
                    PLU yang terhubung ke nomor SPK{' '}
                    <span className="font-medium text-foreground">
                        {spkNo !== '' ? spkNo : '—'}
                    </span>
                </p>

                {rows.length === 0 ? (
                    <p className="text-muted-foreground text-sm">
                        Belum ada PLU yang terhubung ke SPK ini.
                    </p>
                ) : (
                    <div className="spkTableScroll">
                        <table className="spkTable">
                            <thead>
                                <tr>
                                    <th>PLU</th>
                                    <th>Tipe</th>
                                    <th>Tanggal pengiriman</th>
                                    <th>Tanggal diinput inventory</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((row) => (
                                    <tr key={row.plu}>
                                        <td className="font-medium">
                                            {row.plu}
                                        </td>
                                        <td>
                                            {row.productionSpkType?.trim() ??
                                                '—'}
                                        </td>
                                        <td>
                                            {displayDate(row.deliveryDate)}
                                        </td>
                                        <td>
                                            {displayDate(
                                                row.inventoryInputDate,
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </div>
    );
}