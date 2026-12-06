export type ProductSelection = { product_id: number; quantity: number };

export type AssortedDozens = { count: number; selection: ProductSelection[] };

/** Preserve selection order even if the operator returns to a flavor already selected. */
export function changeAssortedSelection(
    selection: ProductSelection[],
    productId: number,
    delta: number,
): ProductSelection[] {
    if (delta > 0) {
        const last = selection.at(-1);

        return last?.product_id === productId
            ? [
                  ...selection.slice(0, -1),
                  { ...last, quantity: last.quantity + delta },
              ]
            : [...selection, { product_id: productId, quantity: delta }];
    }

    let remove = -delta;

    return selection
        .reduceRight<ProductSelection[]>((result, line) => {
            const taken =
                line.product_id === productId
                    ? Math.min(remove, line.quantity)
                    : 0;
            remove -= taken;

            if (line.quantity > taken) {
                result.push({ ...line, quantity: line.quantity - taken });
            }

            return result;
        }, [])
        .reverse();
}
