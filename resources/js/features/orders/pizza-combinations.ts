export type PizzaCombination = {
    first_product_id: number;
    second_product_id: number;
    quantity: number;
};

interface ProductQuantity {
    product_id: number;
    quantity: number;
}

export function pairedPizzaHalves(
    pairs: PizzaCombination[],
    productId: number,
) {
    return pairs.reduce(
        (count, pair) =>
            count +
            (pair.first_product_id === productId ||
            pair.second_product_id === productId
                ? pair.quantity
                : 0),
        0,
    );
}

export function adjustPizzaHalves(
    items: ProductQuantity[],
    pair: PizzaCombination,
    direction: 1 | -1,
): ProductQuantity[] {
    const quantities = new Map(
        items.map((item) => [item.product_id, item.quantity]),
    );

    for (const id of [pair.first_product_id, pair.second_product_id]) {
        const next = (quantities.get(id) ?? 0) + direction * pair.quantity;

        if (next <= 0) {
            quantities.delete(id);
        } else {
            quantities.set(id, next);
        }
    }

    return Array.from(quantities, ([product_id, quantity]) => ({
        product_id,
        quantity,
    }));
}
