import { useForm } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { notifySubmissionFailure } from '@/lib/submission-failure';
import type {
    AdminCreatedOrder,
    AdminCustomerOption,
    AdminOrderForm,
    AdminProductOption,
} from '../admin-order-types';
import { changeAssortedSelection } from '../assorted-selection';
import { postJson } from '../http';
import { adjustPizzaHalves, pairedPizzaHalves } from '../pizza-combinations';
import type { PriceQuote } from '../types';

const createInitialDraft = (today: string): AdminOrderForm => ({
    items: [],
    assorted_dozens: null,
    pizza_combinations: [],
    addons: [],
    condition: 'cooked',
    customer_id: null,
    customer: { name: '', phone: '', address: '' },
    delivery_type: 'pickup',
    delivery_date: today,
    delivery_period: 'night',
    delivery_time: '',
    delivery_address: '',
    notes: '',
    payment_status: 'unpaid',
    payment_method: null,
    discount_type: null,
    discount_value: null,
});

interface AdminOrderDraftOptions {
    initialDraft?: AdminOrderForm;
    initialQuote?: PriceQuote;
    submitUrl?: string;
    submitMethod?: 'post' | 'put';
}

export function useAdminOrderDraft(
    customers: AdminCustomerOption[],
    today: string,
    products: AdminProductOption[],
    assortedDozenPrice: number,
    options: AdminOrderDraftOptions = {},
) {
    const initialDraft = options.initialDraft ?? createInitialDraft(today);
    const form = useForm<AdminOrderForm>(initialDraft);
    const isEmpanada = (id: number) =>
        products.some(
            (product) =>
                product.id === id && product.pricing_family === 'empanada',
        );
    const initialSelection =
        initialDraft.assorted_dozens?.selection ??
        initialDraft.items.filter((item) => isEmpanada(item.product_id));
    const [selection, setSelection] = useState(initialSelection);
    const assortedMax = Math.floor(
        selection.reduce((units, line) => units + line.quantity, 0) / 12,
    );
    const assortedCount = form.data.assorted_dozens?.count ?? 0;
    const setAssortedCount = (count: number) =>
        form.setData(
            'assorted_dozens',
            count > 0 ? { count, selection } : null,
        );
    const initialPreviewKey = JSON.stringify({
        items: initialDraft.items,
        assorted_dozens: initialDraft.assorted_dozens,
        pizza_combinations: initialDraft.pizza_combinations,
        addons: initialDraft.addons,
        condition: initialDraft.condition,
        delivery_type: initialDraft.delivery_type,
        discount_type: initialDraft.discount_type,
        discount_value: initialDraft.discount_value,
    });
    const [quote, setQuote] = useState<PriceQuote | null>(
        options.initialQuote ?? null,
    );
    const [quotedPreviewKey, setQuotedPreviewKey] = useState(
        options.initialQuote ? initialPreviewKey : '',
    );
    const [quoteLoading, setQuoteLoading] = useState(false);
    const [quoteError, setQuoteError] = useState('');
    const [submittingQuickOrder, setSubmittingQuickOrder] = useState(false);
    const [createdOrder, setCreatedOrder] = useState<AdminCreatedOrder | null>(
        null,
    );
    const previewSequence = useRef(0);
    const quickSubmitLocked = useRef(false);
    const autoFilledDeliveryAddress = useRef<string | null>(null);
    const preview = useMemo(
        () => ({
            items: form.data.items,
            assorted_dozens: form.data.assorted_dozens,
            pizza_combinations: form.data.pizza_combinations,
            addons: form.data.addons,
            condition: form.data.condition,
            delivery_type: form.data.delivery_type,
            discount_type: form.data.discount_type,
            discount_value: form.data.discount_value,
        }),
        [
            form.data.items,
            form.data.assorted_dozens,
            form.data.pizza_combinations,
            form.data.addons,
            form.data.condition,
            form.data.delivery_type,
            form.data.discount_type,
            form.data.discount_value,
        ],
    );
    const previewKey = JSON.stringify(preview);
    const isInitialEconomicDraft = previewKey === initialPreviewKey;
    const currentQuote =
        isInitialEconomicDraft && options.initialQuote
            ? options.initialQuote
            : quotedPreviewKey === previewKey
              ? quote
              : null;
    const currentQuoteLoading =
        preview.items.length > 0 &&
        !isInitialEconomicDraft &&
        (quoteLoading || quotedPreviewKey !== previewKey);
    const paymentReady =
        currentQuote?.total === 0 ||
        form.data.payment_status !== 'paid' ||
        form.data.payment_method !== null;

    useEffect(() => {
        const sequence = ++previewSequence.current;

        if (!preview.items.length) {
            return;
        }

        if (options.initialQuote && previewKey === initialPreviewKey) {
            return;
        }

        const timer = window.setTimeout(() => {
            setQuoteLoading(true);
            postJson<{ data: PriceQuote }>(
                '/admin/orders/price-preview',
                preview,
            )
                .then(({ data }) => {
                    if (sequence !== previewSequence.current) {
                        return;
                    }

                    setQuote(data);
                    setQuotedPreviewKey(previewKey);
                    setQuoteError('');
                })
                .catch((error: Error) => {
                    if (sequence !== previewSequence.current) {
                        return;
                    }

                    setQuote(null);
                    setQuoteError(error.message);
                })
                .finally(() => {
                    if (sequence === previewSequence.current) {
                        setQuoteLoading(false);
                    }
                });
        }, 250);

        return () => window.clearTimeout(timer);
    }, [initialPreviewKey, options.initialQuote, preview, previewKey]);

    const changeProduct = (id: number, increment: number) => {
        const found = form.data.items.find((item) => item.product_id === id);
        const quantity = Math.min(
            120,
            Math.max(0, (found?.quantity ?? 0) + increment),
        );

        if (quantity < pairedPizzaHalves(form.data.pizza_combinations, id)) {
            notifySubmissionFailure(
                'Quitá la pizza combinada antes de quitar una de sus mitades.',
            );

            return;
        }

        const items =
            quantity <= 0
                ? form.data.items.filter((item) => item.product_id !== id)
                : found
                  ? form.data.items.map((item) =>
                        item.product_id === id ? { ...item, quantity } : item,
                    )
                  : [...form.data.items, { product_id: id, quantity }];

        const delta = quantity - (found?.quantity ?? 0);
        const updatedSelection =
            delta < 0 || isEmpanada(id)
                ? changeAssortedSelection(selection, id, delta)
                : selection;
        setSelection(updatedSelection);
        form.setData((data) => ({
            ...data,
            items,
            assorted_dozens:
                assortedCount > 0
                    ? { count: assortedCount, selection: updatedSelection }
                    : null,
        }));

        if (items.length === 0) {
            previewSequence.current += 1;
            setQuote(null);
            setQuotedPreviewKey('');
            setQuoteError('');
            setQuoteLoading(false);
        }
    };

    const removeProduct = (id: number) => changeProduct(id, -120);
    const pizzaOptions = products.filter(
        (product) =>
            product.is_sellable !== false &&
            product.pizza_whole_product_id != null &&
            products.some(
                (whole) =>
                    whole.id === product.pizza_whole_product_id &&
                    whole.is_sellable !== false,
            ),
    );
    const addPizzaCombination = (left: number, right: number) => {
        if (
            left === right ||
            ![left, right].every((id) =>
                pizzaOptions.some((choice) => choice.id === id),
            )
        ) {
            return false;
        }

        const [first, second] = left < right ? [left, right] : [right, left];
        const pair = {
            first_product_id: first,
            second_product_id: second,
            quantity: 1,
        };
        const items = adjustPizzaHalves(form.data.items, pair, 1);

        if (items.length > 50 || items.some((item) => item.quantity > 120)) {
            notifySubmissionFailure(
                'El pedido alcanzó el máximo de productos o unidades.',
            );

            return false;
        }

        const recorded = form.data.pizza_combinations.find(
            (item) =>
                item.first_product_id === first &&
                item.second_product_id === second,
        );
        form.setData((data) => ({
            ...data,
            items,
            pizza_combinations: recorded
                ? data.pizza_combinations.map((item) =>
                      item === recorded
                          ? { ...item, quantity: item.quantity + 1 }
                          : item,
                  )
                : [...data.pizza_combinations, pair],
        }));

        return true;
    };
    const removePizzaCombination = (index: number) => {
        const pair = form.data.pizza_combinations[index];

        if (!pair) {
            return;
        }

        form.setData((data) => ({
            ...data,
            items: adjustPizzaHalves(data.items, { ...pair, quantity: 1 }, -1),
            pizza_combinations: data.pizza_combinations.flatMap(
                (candidate, position) =>
                    position !== index
                        ? [candidate]
                        : candidate.quantity > 1
                          ? [{ ...candidate, quantity: candidate.quantity - 1 }]
                          : [],
            ),
        }));
    };

    const changeAddon = (id: number, increment: number) => {
        const found = form.data.addons.find((item) => item.addon_id === id);
        const quantity = Math.min(100, (found?.quantity ?? 0) + increment);
        form.setData(
            'addons',
            quantity <= 0
                ? form.data.addons.filter((item) => item.addon_id !== id)
                : found
                  ? form.data.addons.map((item) =>
                        item.addon_id === id ? { ...item, quantity } : item,
                    )
                  : [...form.data.addons, { addon_id: id, quantity }],
        );
    };

    const selectCustomer = (value: string) => {
        if (value === 'new') {
            form.setData((data) => ({
                ...data,
                customer_id: null,
                customer: { name: '', phone: '', address: '' },
                delivery_address:
                    data.delivery_address === autoFilledDeliveryAddress.current
                        ? ''
                        : data.delivery_address,
            }));
            autoFilledDeliveryAddress.current = null;

            return;
        }

        const customer = customers.find((item) => item.id === Number(value));

        if (!customer) {
            return;
        }

        form.setData((data) => {
            const wasAutoFilled =
                Boolean(data.delivery_address) &&
                data.delivery_address === autoFilledDeliveryAddress.current;
            const canAutoFill =
                data.delivery_type === 'delivery' &&
                (!data.delivery_address || wasAutoFilled);
            const deliveryAddress = canAutoFill
                ? (customer.address ?? '')
                : wasAutoFilled
                  ? ''
                  : data.delivery_address;

            autoFilledDeliveryAddress.current = canAutoFill
                ? deliveryAddress || null
                : null;

            return {
                ...data,
                customer_id: customer.id,
                customer: { name: '', phone: '', address: '' },
                delivery_address: deliveryAddress,
            };
        });
    };

    const selectDeliveryType = (
        deliveryType: 'pickup' | 'delivery' | 'dine_in',
    ) => {
        form.setData((data) => {
            if (deliveryType !== 'delivery' || data.delivery_address) {
                return { ...data, delivery_type: deliveryType };
            }

            const customer = customers.find(
                (item) => item.id === data.customer_id,
            );
            const deliveryAddress = customer?.address ?? '';
            autoFilledDeliveryAddress.current = deliveryAddress || null;

            return {
                ...data,
                delivery_type: deliveryType,
                delivery_address: deliveryAddress,
            };
        });
    };

    const setDeliveryAddress = (deliveryAddress: string) => {
        autoFilledDeliveryAddress.current = null;
        form.setData('delivery_address', deliveryAddress);
    };

    const setCustomerAddress = (customerAddress: string) => {
        form.setData((data) => {
            const shouldSyncDeliveryAddress =
                data.delivery_type === 'delivery' &&
                (!data.delivery_address ||
                    data.delivery_address ===
                        autoFilledDeliveryAddress.current);

            if (shouldSyncDeliveryAddress) {
                autoFilledDeliveryAddress.current = customerAddress || null;
            }

            return {
                ...data,
                customer: { ...data.customer, address: customerAddress },
                delivery_address: shouldSyncDeliveryAddress
                    ? customerAddress
                    : data.delivery_address,
            };
        });
    };

    const discard = () => {
        previewSequence.current += 1;
        autoFilledDeliveryAddress.current = null;
        setSelection(initialSelection);
        form.setData(initialDraft);
        form.clearErrors();
        setQuote(null);
        setQuotedPreviewKey('');
        setQuoteError('');
        setQuoteLoading(false);
        setCreatedOrder(null);
    };

    /** `quick`: "Pedido rápido", products only; the backend makes it a pickup for today awaiting confirmation. */
    const submitQuickOrder = async ({
        quick = false,
    }: { quick?: boolean } = {}) => {
        if (
            quickSubmitLocked.current ||
            !currentQuote ||
            currentQuoteLoading ||
            !paymentReady
        ) {
            if (!paymentReady) {
                form.setError('payment_method', 'Seleccioná un medio de pago.');
            }

            return null;
        }

        quickSubmitLocked.current = true;
        setSubmittingQuickOrder(true);
        form.clearErrors();

        try {
            const anonymous = {
                customer_id: null,
                customer: null,
                delivery_date: null,
                delivery_period: null,
                delivery_time: null,
                delivery_address: null,
            };
            const { data } = await postJson<{ data: AdminCreatedOrder }>(
                '/admin/orders',
                quick
                    ? {
                          ...form.data,
                          ...anonymous,
                          quick: true,
                          delivery_type: 'pickup',
                      }
                    : form.data.delivery_type === 'dine_in'
                      ? {
                            // A counter order is immediate: no schedule or address,
                            // but an optional free name or assigned client is kept.
                            ...form.data,
                            delivery_date: null,
                            delivery_period: null,
                            delivery_time: null,
                            delivery_address: null,
                            customer:
                                form.data.customer_id === null &&
                                form.data.customer.name.trim() !== ''
                                    ? form.data.customer
                                    : null,
                        }
                      : form.data,
            );
            setCreatedOrder(data);
            autoFilledDeliveryAddress.current = null;
            setSelection([]);
            form.setData(createInitialDraft(today));
            form.clearErrors();
            setQuote(null);
            setQuotedPreviewKey('');
            setQuoteError('');
            setQuoteLoading(false);

            return data;
        } catch (error) {
            const message =
                error instanceof Error
                    ? error.message
                    : 'No pudimos crear el pedido.';
            form.setError('items', message);
            notifySubmissionFailure(message);

            return null;
        } finally {
            quickSubmitLocked.current = false;
            setSubmittingQuickOrder(false);
        }
    };

    const submitFullOrder = () => {
        if (!paymentReady) {
            form.setError('payment_method', 'Seleccioná un medio de pago.');

            return;
        }

        const url = options.submitUrl ?? '/admin/orders';

        if (options.submitMethod === 'put') {
            form.put(url);

            return;
        }

        form.post(url);
    };

    return {
        form,
        quote: currentQuote,
        quoteLoading: currentQuoteLoading,
        quoteError,
        paymentReady,
        changeProduct,
        assortedDozen: {
            count: assortedCount,
            max: assortedMax,
            price: assortedDozenPrice,
            onChange: setAssortedCount,
        },
        pizzaCombinations: {
            options: pizzaOptions,
            pairs: form.data.pizza_combinations,
            labelFor: (id: number) =>
                products.find((product) => product.id === id)?.name ??
                'Media pizza',
            add: addPizzaCombination,
            remove: removePizzaCombination,
        },
        removeProduct,
        changeAddon,
        selectCustomer,
        selectDeliveryType,
        setDeliveryAddress,
        setCustomerAddress,
        discard,
        submitFullOrder,
        submitQuickOrder,
        submittingQuickOrder,
        createdOrder,
        today,
        clearCreatedOrder: () => setCreatedOrder(null),
    };
}

export type AdminOrderDraft = ReturnType<typeof useAdminOrderDraft>;
