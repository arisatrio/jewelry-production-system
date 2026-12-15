import {
    SpkInformasiProduksiAsideSection,
    type SpkApprovalFooterColumn,
} from '@/components/spk/spk-informasi-produksi-panel';
import type { SpkDetail, SpkItemDetail } from '@/components/spk/types';

export type PasangBatuInformasiSpkAside = {
    production: SpkDetail;
    item: SpkItemDetail;
    approvalFooter: SpkApprovalFooterColumn[];
};

export function PasangBatuInformasiSpkCard({
    aside,
}: {
    aside: PasangBatuInformasiSpkAside | null;
}) {
    if (aside === null) {
        return (
            <section
                className="spkDetailCard spkDetailPageAsideCard"
                aria-label="Informasi SPK"
            >
                <p className="text-sm text-slate-600">
                    Belum ada SPK pada dokumen ini.
                </p>
            </section>
        );
    }

    return (
        <SpkInformasiProduksiAsideSection
            production={aside.production}
            item={aside.item}
            approvalFooter={aside.approvalFooter}
        />
    );
}