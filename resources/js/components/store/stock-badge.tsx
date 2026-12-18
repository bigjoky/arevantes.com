export function StockBadge({ stock }: { stock: number }) {
    if (stock <= 0) {
        return (
            <span className="self-start rounded-full bg-[#eef1f0] px-2.5 py-0.5 text-[13px] font-semibold text-[#3f4f4a]">
                Sin stock
            </span>
        );
    }

    return (
        <span className="self-start rounded-full bg-[#e0f2e6] px-2.5 py-0.5 text-[13px] font-semibold text-[#1d5a2e]">
            {stock === 1 ? '1 disponible' : `${stock} disponibles`}
        </span>
    );
}
