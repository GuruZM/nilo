import * as React from 'react';

/**
 * Cards are drawn at 10 SVG units per millimetre on the 85 × 55 mm size most
 * printers in the region cut to. Every export (preview, PNG, print sheet) is
 * this same markup, so what the user sees is what comes out of the printer.
 */
export const CARD_WIDTH = 850;
export const CARD_HEIGHT = 550;
export const CARD_WIDTH_MM = 85;
export const CARD_HEIGHT_MM = 55;

/**
 * System fonts only: a canvas rasterising an SVG cannot reach the page's web
 * fonts, so anything else would make the PNG differ from the preview.
 */
const FONT_FAMILY = 'Helvetica, Arial, sans-serif';

export const DEFAULT_BRAND_COLOR = '#00417D';

export type CardLayout = 'classic' | 'band' | 'centered';
export type CardSide = 'front' | 'back';

export interface CardDetails {
    fullName: string;
    jobTitle: string;
    companyName: string;
    phone: string;
    email: string;
    website: string;
    address: string;
    tagline: string;
    brandColor: string;
    logoUrl: string | null;
}

export function normalizeHexColor(value: string | null | undefined): string {
    const trimmed = (value ?? '').trim();

    if (/^#[0-9a-f]{6}$/i.test(trimmed)) {
        return trimmed.toUpperCase();
    }

    if (/^#[0-9a-f]{3}$/i.test(trimmed)) {
        const [, r, g, b] = trimmed;

        return `#${r}${r}${g}${g}${b}${b}`.toUpperCase();
    }

    return DEFAULT_BRAND_COLOR;
}

/** Dark ink on light brand colours, white on everything else. */
function inkOn(hex: string): string {
    const value = normalizeHexColor(hex).slice(1);
    const [r, g, b] = [0, 2, 4].map((i) => {
        const channel = parseInt(value.slice(i, i + 2), 16) / 255;

        return channel <= 0.03928
            ? channel / 12.92
            : ((channel + 0.055) / 1.055) ** 2.4;
    });
    const luminance = 0.2126 * r + 0.7152 * g + 0.0722 * b;

    return luminance > 0.45 ? '#0F172A' : '#FFFFFF';
}

/** Greedy word wrap; the last allowed line is ellipsised if text remains. */
function wrapText(text: string, maxChars: number, maxLines: number): string[] {
    const words = text.replace(/\s+/g, ' ').trim().split(' ').filter(Boolean);
    const lines: string[] = [];
    let current = '';

    for (const word of words) {
        const candidate = current ? `${current} ${word}` : word;

        if (candidate.length <= maxChars || !current) {
            current = candidate;
            continue;
        }

        lines.push(current);
        current = word;
    }

    if (current) {
        lines.push(current);
    }

    if (lines.length <= maxLines) {
        return lines;
    }

    const kept = lines.slice(0, maxLines);
    const last = kept[maxLines - 1];
    kept[maxLines - 1] =
        (last.length >= maxChars ? last.slice(0, maxChars - 1) : last) + '…';

    return kept;
}

interface ContactLine {
    label: string;
    value: string;
}

function contactLines(
    details: CardDetails,
    addressChars: number,
): ContactLine[] {
    const lines: ContactLine[] = [];

    if (details.phone.trim()) {
        lines.push({ label: 'T', value: details.phone.trim() });
    }

    if (details.email.trim()) {
        lines.push({ label: 'E', value: details.email.trim() });
    }

    if (details.website.trim()) {
        lines.push({ label: 'W', value: details.website.trim() });
    }

    if (details.address.trim()) {
        wrapText(details.address, addressChars, 2).forEach((value, index) =>
            lines.push({ label: index === 0 ? 'A' : '', value }),
        );
    }

    return lines;
}

function ContactBlock({
    lines,
    x,
    y,
    color,
    accent,
    anchor = 'start',
    lineHeight = 36,
}: {
    lines: ContactLine[];
    x: number;
    y: number;
    color: string;
    accent: string;
    anchor?: 'start' | 'middle';
    lineHeight?: number;
}) {
    return (
        <>
            {lines.map((line, index) => (
                <text
                    key={`${line.label}-${index}`}
                    x={x}
                    y={y + index * lineHeight}
                    fontSize={23}
                    fill={color}
                    textAnchor={anchor}
                >
                    {line.label && anchor === 'start' ? (
                        <tspan fontWeight={700} fill={accent}>
                            {line.label}
                            {'  '}
                        </tspan>
                    ) : null}
                    {!line.label && anchor === 'start' ? (
                        <tspan fill="transparent">{'E  '}</tspan>
                    ) : null}
                    {line.value}
                </text>
            ))}
        </>
    );
}

/** The logo in a box, or the company name standing in for it. */
function Mark({
    details,
    x,
    y,
    width,
    height,
    align,
    color,
    fontSize,
}: {
    details: CardDetails;
    x: number;
    y: number;
    width: number;
    height: number;
    align: 'start' | 'middle';
    color: string;
    fontSize: number;
}) {
    if (details.logoUrl) {
        return (
            <image
                data-card-logo
                href={details.logoUrl}
                x={x}
                y={y}
                width={width}
                height={height}
                preserveAspectRatio={
                    align === 'middle' ? 'xMidYMid meet' : 'xMinYMid meet'
                }
            />
        );
    }

    const lines = wrapText(details.companyName || 'Your company', 22, 2);
    const textX = align === 'middle' ? x + width / 2 : x;
    const firstBaseline =
        y +
        height / 2 -
        ((lines.length - 1) * fontSize * 1.15) / 2 +
        fontSize / 3;

    return (
        <>
            {lines.map((line, index) => (
                <text
                    key={index}
                    x={textX}
                    y={firstBaseline + index * fontSize * 1.15}
                    fontSize={fontSize}
                    fontWeight={700}
                    fill={color}
                    textAnchor={align}
                >
                    {line}
                </text>
            ))}
        </>
    );
}

function ClassicFront({ details }: { details: CardDetails }) {
    const brand = normalizeHexColor(details.brandColor);
    const lines = contactLines(details, 46);
    const contactTop = CARD_HEIGHT - 70 - (lines.length - 1) * 34;

    return (
        <>
            <rect width={CARD_WIDTH} height={CARD_HEIGHT} fill="#FFFFFF" />
            <rect
                y={CARD_HEIGHT - 22}
                width={CARD_WIDTH}
                height={22}
                fill={brand}
            />

            <Mark
                details={details}
                x={60}
                y={45}
                width={260}
                height={95}
                align="start"
                color={brand}
                fontSize={34}
            />

            <text x={60} y={222} fontSize={46} fontWeight={700} fill="#0F172A">
                {details.fullName || 'Your name'}
            </text>
            {details.jobTitle ? (
                <text
                    x={60}
                    y={260}
                    fontSize={24}
                    fill={brand}
                    letterSpacing={1}
                >
                    {details.jobTitle.toUpperCase()}
                </text>
            ) : null}

            <ContactBlock
                lines={lines}
                x={60}
                y={contactTop}
                color="#334155"
                accent={brand}
                lineHeight={34}
            />
        </>
    );
}

function BandFront({ details }: { details: CardDetails }) {
    const brand = normalizeHexColor(details.brandColor);
    const ink = inkOn(brand);
    const bandWidth = 300;
    const lines = contactLines(details, 30);

    return (
        <>
            <rect width={CARD_WIDTH} height={CARD_HEIGHT} fill="#FFFFFF" />
            <rect width={bandWidth} height={CARD_HEIGHT} fill={brand} />

            {details.logoUrl ? (
                <rect
                    x={40}
                    y={CARD_HEIGHT / 2 - 90}
                    width={bandWidth - 80}
                    height={180}
                    rx={24}
                    fill="#FFFFFF"
                />
            ) : null}
            <Mark
                details={details}
                x={60}
                y={CARD_HEIGHT / 2 - 70}
                width={bandWidth - 120}
                height={140}
                align="middle"
                color={ink}
                fontSize={30}
            />

            <text
                x={bandWidth + 50}
                y={130}
                fontSize={42}
                fontWeight={700}
                fill="#0F172A"
            >
                {details.fullName || 'Your name'}
            </text>
            {details.jobTitle ? (
                <text x={bandWidth + 50} y={170} fontSize={23} fill={brand}>
                    {details.jobTitle}
                </text>
            ) : null}
            <rect
                x={bandWidth + 50}
                y={200}
                width={70}
                height={5}
                fill={brand}
            />

            <ContactBlock
                lines={lines}
                x={bandWidth + 50}
                y={265}
                color="#334155"
                accent={brand}
            />
        </>
    );
}

function CenteredFront({ details }: { details: CardDetails }) {
    const brand = normalizeHexColor(details.brandColor);
    const lines = contactLines(details, 46).map((line) => line.value);
    const center = CARD_WIDTH / 2;

    return (
        <>
            <rect width={CARD_WIDTH} height={CARD_HEIGHT} fill="#FFFFFF" />
            <rect width={CARD_WIDTH} height={10} fill={brand} />

            <Mark
                details={details}
                x={center - 140}
                y={45}
                width={280}
                height={100}
                align="middle"
                color={brand}
                fontSize={32}
            />

            <text
                x={center}
                y={225}
                fontSize={44}
                fontWeight={700}
                fill="#0F172A"
                textAnchor="middle"
            >
                {details.fullName || 'Your name'}
            </text>
            {details.jobTitle ? (
                <text
                    x={center}
                    y={262}
                    fontSize={23}
                    fill={brand}
                    textAnchor="middle"
                    letterSpacing={1}
                >
                    {details.jobTitle.toUpperCase()}
                </text>
            ) : null}
            <rect x={center - 30} y={288} width={60} height={4} fill={brand} />

            {lines.map((value, index) => (
                <text
                    key={index}
                    x={center}
                    y={345 + index * 33}
                    fontSize={22}
                    fill="#334155"
                    textAnchor="middle"
                >
                    {value}
                </text>
            ))}
        </>
    );
}

function Back({ details }: { details: CardDetails }) {
    const brand = normalizeHexColor(details.brandColor);
    const ink = inkOn(brand);
    const center = CARD_WIDTH / 2;
    const taglineLines = details.tagline.trim()
        ? wrapText(details.tagline, 44, 2)
        : [];

    return (
        <>
            <rect width={CARD_WIDTH} height={CARD_HEIGHT} fill={brand} />

            {details.logoUrl ? (
                <rect
                    x={center - 170}
                    y={110}
                    width={340}
                    height={190}
                    rx={28}
                    fill="#FFFFFF"
                />
            ) : null}
            <Mark
                details={details}
                x={center - 140}
                y={130}
                width={280}
                height={150}
                align="middle"
                color={ink}
                fontSize={46}
            />

            {taglineLines.map((line, index) => (
                <text
                    key={index}
                    x={center}
                    y={370 + index * 34}
                    fontSize={25}
                    fill={ink}
                    textAnchor="middle"
                    opacity={0.9}
                >
                    {line}
                </text>
            ))}

            {details.website.trim() ? (
                <text
                    x={center}
                    y={CARD_HEIGHT - 50}
                    fontSize={22}
                    fontWeight={700}
                    fill={ink}
                    textAnchor="middle"
                    letterSpacing={2}
                >
                    {details.website.trim()}
                </text>
            ) : null}
        </>
    );
}

export const BusinessCard = React.forwardRef<
    SVGSVGElement,
    {
        details: CardDetails;
        layout: CardLayout;
        side: CardSide;
        className?: string;
    }
>(function BusinessCard({ details, layout, side, className }, ref) {
    return (
        <svg
            ref={ref}
            xmlns="http://www.w3.org/2000/svg"
            viewBox={`0 0 ${CARD_WIDTH} ${CARD_HEIGHT}`}
            fontFamily={FONT_FAMILY}
            className={className}
            role="img"
            aria-label={`Business card ${side}`}
        >
            {side === 'back' ? (
                <Back details={details} />
            ) : layout === 'band' ? (
                <BandFront details={details} />
            ) : layout === 'centered' ? (
                <CenteredFront details={details} />
            ) : (
                <ClassicFront details={details} />
            )}
        </svg>
    );
});
