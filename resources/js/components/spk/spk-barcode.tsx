import { QRCodeSVG } from 'qrcode.react';

type SpkBarcodeProps = {
    value: string;
    label: string;
    size?: number;
    asLink?: boolean;
};

export function SpkBarcode({
    value,
    label,
    size = 148,
    asLink = true,
}: SpkBarcodeProps) {
    if (value === '') {
        return null;
    }

    const qr = (
        <QRCodeSVG
            value={value}
            size={size}
            level="M"
            marginSize={1}
            bgColor="#ffffff"
            fgColor="#111827"
            className="spkBarcodeSvg"
        />
    );

    if (!asLink) {
        return (
            <span
                className="spkBarcode"
                style={{ width: size, height: size }}
                aria-hidden
            >
                {qr}
            </span>
        );
    }

    return (
        <a
            href={value}
            className="spkBarcode"
            style={{ width: size, height: size }}
            title={`Scan untuk membuka ${label}`}
            aria-label={`QR code menuju detail SPK ${label}`}
        >
            {qr}
        </a>
    );
}
