import { Button } from '@ui5/webcomponents-react/Button';
import { MessageStrip } from '@ui5/webcomponents-react/MessageStrip';
import { SpkStatusListBody } from '@/components/spk/spk-status-list-dialog';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

type SpkOpenSkuConflictDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    listUrl: string | null;
    requestId: number;
    skuLabel?: string;
    confirming: boolean;
    onConfirm: () => void;
};

export function SpkOpenSkuConflictDialog({
    open,
    onOpenChange,
    listUrl,
    requestId,
    skuLabel,
    confirming,
    onConfirm,
}: SpkOpenSkuConflictDialogProps) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="spkAlertModal spkStatusListModal">
                <DialogHeader>
                    <DialogTitle>SPK OPEN dengan SKU sama</DialogTitle>
                    <DialogDescription>
                        Terdapat SPK lain yang belum selesai (barang jadi) dengan
                        SKU yang sama
                        {skuLabel ? ` (${skuLabel})` : ''}. Tinjau daftar
                        berikut sebelum melanjutkan pembuatan SPK.
                    </DialogDescription>
                </DialogHeader>

                <MessageStrip design="Critical" hideCloseButton>
                    SKU ini masih diproses pada SPK di bawah. Lanjutkan hanya
                    jika Anda yakin ingin membuat SPK baru dengan SKU yang sama.
                </MessageStrip>

                {listUrl !== null ? (
                    <SpkStatusListBody
                        key={`${listUrl}-${requestId}`}
                        listUrl={listUrl}
                        onNavigate={() => onOpenChange(false)}
                    />
                ) : null}

                <DialogFooter className="gap-2 sm:justify-end">
                    <Button
                        design="Transparent"
                        disabled={confirming}
                        onClick={() => onOpenChange(false)}
                    >
                        Batal
                    </Button>
                    <Button
                        design="Emphasized"
                        disabled={confirming}
                        onClick={onConfirm}
                    >
                        {confirming ? 'Menyimpan...' : 'Konfirmasi Proses SPK'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}