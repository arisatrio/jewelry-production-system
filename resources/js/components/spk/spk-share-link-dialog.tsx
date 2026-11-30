import chainLinkIcon from '@ui5/webcomponents-icons/dist/chain-link.js';
import { useEffect, useState, type ReactElement } from 'react';
import { Icon } from '@ui5/webcomponents-react/Icon';
import {
    spkProsesTerakhirLabel,
    spkProsesTerakhirLabelIsEmpty,
} from '@/components/spk/spk-proses-terakhir-display';
import type { SpkDetail, SpkItemDetail } from '@/components/spk/types';
import { useClipboard } from '@/hooks/use-clipboard';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Button } from '@ui5/webcomponents-react/Button';

type SpkShareLinkDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    shareUrl: string;
    production: SpkDetail;
    item: SpkItemDetail;
};

const SHARE_MESSAGE_MONTHS = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'May',
    'Jun',
    'Jul',
    'Aug',
    'Sep',
    'Oct',
    'Nov',
    'Dec',
] as const;

export function formatSpkShareGeneratedAt(date: Date): string {
    const day = String(date.getDate()).padStart(2, '0');
    const month = SHARE_MESSAGE_MONTHS[date.getMonth()] ?? '';
    const year = date.getFullYear();
    const hours = String(date.getHours()).padStart(2, '0');
    const minutes = String(date.getMinutes()).padStart(2, '0');

    return `${day}-${month}-${year} ${hours}:${minutes}`;
}

function formatShareSkuLine(item: SpkItemDetail): string {
    const sku = (item.skuCode ?? '').trim();
    const description = (item.description ?? '').trim();
    const parts: string[] = [];

    if (sku !== '' && sku !== '-') {
        parts.push(sku);
    }

    if (description !== '' && description !== '-') {
        parts.push(description);
    }

    if (parts.length > 0) {
        return parts.join(' ');
    }

    const typeCode = (item.typeCode ?? '').trim();
    const productItemName = (item.productItemName ?? '').trim();
    const typeParts = [typeCode, productItemName].filter(
        (part) => part !== '' && part !== '-',
    );

    if (typeParts.length > 0) {
        return typeParts.join(' | ');
    }

    const name = (item.name ?? '').trim();

    if (name !== '' && name !== '-') {
        return name;
    }

    return '—';
}

function formatShareLastProcess(production: SpkDetail): string {
    const label = spkProsesTerakhirLabel(production);

    if (spkProsesTerakhirLabelIsEmpty(label)) {
        return 'Belum diproses';
    }

    const date = (production.prosesTerakhirDate ?? '').trim();

    if (date !== '' && date !== '-') {
        return `${label} pada ${date}`;
    }

    return label;
}

function formatShareStatus(production: SpkDetail): string {
    const workflowLabel = production.workflowStatus?.label?.trim() ?? '';

    if (workflowLabel !== '') {
        if (production.workflowStatus?.isOverdue === true) {
            return `${workflowLabel} (Overdue)`;
        }

        return workflowLabel;
    }

    const status = production.status?.trim() ?? '';

    if (status !== '' && status !== '-') {
        return status;
    }

    return '—';
}

export function buildSpkPublicShareChatMessage(
    spkNo: string,
    skuLine: string,
    statusLine: string,
    lastProcess: string,
    lastUpdatedAt: string,
    shareUrl: string,
): string {
    return [
        `No SPK : ${spkNo}`,
        `SKU : ${skuLine}`,
        `Status : ${statusLine}`,
        `Proses Terakhir : ${lastProcess}`,
        `Terakhir diperbarui : ${lastUpdatedAt}`,
        '',
        `klik ${shareUrl} untuk melihat informasi selengkapnya`,
    ].join('\n');
}

export function buildWhatsAppShareUrl(text: string): string {
    const params = new URLSearchParams({ text });

    return `https://api.whatsapp.com/send?${params.toString()}`;
}

export function buildSpkShareChatMessage(
    production: SpkDetail,
    item: SpkItemDetail,
    shareUrl: string,
    generatedAt: Date = new Date(),
): string {
    const spkNo = production.produksiNo.trim();

    return buildSpkPublicShareChatMessage(
        spkNo !== '' ? spkNo : '—',
        formatShareSkuLine(item),
        formatShareStatus(production),
        formatShareLastProcess(production),
        formatSpkShareGeneratedAt(generatedAt),
        shareUrl,
    );
}

type SpkWhatsappShareLinkProps = {
    production: SpkDetail;
    item: SpkItemDetail;
    shareUrl: string;
    className?: string;
    generatedAt?: Date;
    iconSize?: number;
};

export function SpkWhatsappShareLink({
    production,
    item,
    shareUrl,
    className = 'spkShareLinkWhatsapp',
    generatedAt = new Date(),
    iconSize = 20,
}: SpkWhatsappShareLinkProps): ReactElement {
    const shareMessage = buildSpkShareChatMessage(
        production,
        item,
        shareUrl,
        generatedAt,
    );
    const whatsappUrl = buildWhatsAppShareUrl(shareMessage);

    return (
        <a
            className={className}
            href={whatsappUrl}
            target="_blank"
            rel="noopener noreferrer"
            aria-label="Kirim WhatsApp"
            title="Kirim WhatsApp"
        >
            <WhatsappShareIcon size={iconSize} />
            <span>Kirim WhatsApp</span>
        </a>
    );
}

function WhatsappShareIcon({ size = 20 }: { size?: number }): ReactElement {
    return (
        <svg
            xmlns="http://www.w3.org/2000/svg"
            viewBox="0 0 24 24"
            width={size}
            height={size}
            fill="currentColor"
            aria-hidden
        >
            <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z" />
        </svg>
    );
}

export function SpkShareLinkDialog({
    open,
    onOpenChange,
    shareUrl,
    production,
    item,
}: SpkShareLinkDialogProps) {
    const [generatedAt, setGeneratedAt] = useState(() => new Date());

    useEffect(() => {
        if (open) {
            setGeneratedAt(new Date());
        }
    }, [open]);

    const shareMessage = buildSpkShareChatMessage(
        production,
        item,
        shareUrl,
        generatedAt,
    );
    const [copiedText, copy] = useClipboard();
    const copied = copiedText === shareMessage;

    const handleCopy = async (): Promise<void> => {
        await copy(shareMessage);
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="spkShareLinkDialog">
                <DialogHeader>
                    <DialogTitle className="spkShareLinkDialogTitle">
                        <Icon name={chainLinkIcon} mode="Decorative" />
                        Bagikan informasi produksi
                    </DialogTitle>
                    <DialogDescription>
                        Salin pesan, atau bagikan lewat WhatsApp untuk memilih
                        kontak penerima.
                    </DialogDescription>
                </DialogHeader>
                <div className="spkShareLinkField">
                    <textarea
                        className="spkShareLinkMessage"
                        value={shareMessage}
                        readOnly
                        rows={9}
                        aria-label="Pesan bagikan SPK"
                        onFocus={(event) => event.currentTarget.select()}
                    />
                </div>
                <DialogFooter className="spkShareLinkDialogFooter">
                    <Button
                        design="Transparent"
                        onClick={() => onOpenChange(false)}
                    >
                        Tutup
                    </Button>
                    <SpkWhatsappShareLink
                        production={production}
                        item={item}
                        shareUrl={shareUrl}
                        generatedAt={generatedAt}
                    />
                    <Button design="Emphasized" onClick={() => void handleCopy()}>
                        {copied ? 'Tersalin' : 'Salin pesan'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}