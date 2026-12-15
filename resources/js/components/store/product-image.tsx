import { Package } from 'lucide-react';

export function ProductImage({
    src,
    alt,
    className = '',
}: {
    src: string | null;
    alt: string;
    className?: string;
}) {
    if (src) {
        return (
            <img
                src={src}
                alt={alt}
                className={`bg-[#e8efec] object-cover ${className}`}
            />
        );
    }

    return (
        <div
            className={`flex items-center justify-center bg-[#e8efec] ${className}`}
        >
            <Package
                aria-hidden="true"
                className="size-14 text-[#7d968e]"
                strokeWidth={1.5}
            />
        </div>
    );
}
