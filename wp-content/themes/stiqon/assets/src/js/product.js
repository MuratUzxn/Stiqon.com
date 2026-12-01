import { closest } from './variation-match.js';

/**
 * Behaviour of the product page. Loaded only on product pages (see app.js).
 */
export default function register(Alpine) {
    /**
     * The product page. Its options are radio buttons that work on their own;
     * this keeps what surrounds them in step with the choice: the drawing, the
     * price without VAT, a choice that exists as a variation – and WooCommerce's
     * own script, which reads a select element per option.
     */
    Alpine.data('productOptions', () => ({
        form: null,

        /** What was changed besides the visitor's own choice, in words. */
        note: '',

        init() {
            this.form = this.$root.querySelector('form.variations_form');

            if (!this.form) {
                return;
            }

            this.form.addEventListener('change', (event) => {
                if (event.target.matches('input[type="radio"][data-select]')) {
                    this.settle(event.target);
                    this.pass();
                    this.follow();
                }
            });

            this.listen();

            // A page restored from the browser's memory may come back with other pills
            // checked than the page was sent with.
            this.pass();
            this.follow();
        },

        /**
         * The arrows on the drawing: the value before or after the one shown, of the
         * option the drawing shows – chosen as if its card had been clicked.
         */
        step(direction) {
            const stage = this.$root.querySelector('[data-product-stage]');
            const radios = this.radios().filter((radio) => radio.name === stage?.dataset.option);
            const current = radios.findIndex((radio) => radio.checked);

            if (radios.length > 1) {
                this.choose(radios[(current + direction + radios.length) % radios.length]);
            }
        },

        /** A small drawing under the stage: its value of the option the drawing shows. */
        show(value) {
            const stage = this.$root.querySelector('[data-product-stage]');
            const radio = this.radios().find((radio) => radio.name === stage?.dataset.option && radio.value === value);

            if (radio && !radio.checked) {
                this.choose(radio);
            }
        },

        /** Checks a radio button the way a click would, so everything that follows a choice follows. */
        choose(radio) {
            radio.checked = true;
            radio.dispatchEvent(new Event('change', { bubbles: true }));
        },

        /**
         * WooCommerce's script says which variation a choice makes – found in the
         * list it has in the page or, for a product with many variations, asked of
         * the server. The price without VAT follows what it says. Its events are
         * jQuery's own, which an ordinary listener never hears.
         */
        listen() {
            const net = this.$root.querySelector('[data-net-price]');
            const total = this.$root.querySelector('[data-total]');

            if (!window.jQuery) {
                return;
            }

            const show = (text) => {
                if (net) {
                    net.innerHTML = text ?? '';
                    net.hidden = !text;
                }
            };

            const sum = (variation) => {
                if (total) {
                    total.textContent = Number.isFinite(variation?.display_price) ? this.money(variation.display_price) : '';
                }
            };

            window.jQuery(this.form)
                .on('found_variation.stiqon', (event, variation) => {
                    show(variation?.stiqon_net_price);
                    sum(variation);
                })
                .on('reset_data.stiqon', () => {
                    show('');
                    sum(null);
                });
        },

        /** An amount the way the shop writes it: "24,90 €". */
        money(amount) {
            const currency = this.form.dataset.currency || 'EUR';

            return new Intl.NumberFormat(document.documentElement.lang || 'de-DE', { style: 'currency', currency }).format(amount);
        },

        /** The pills of all options. */
        radios() {
            return [...this.form.querySelectorAll('input[type="radio"][data-select]')];
        },

        /** What is chosen now: { attribute_pa_material: 'vinyl', … }. */
        chosen() {
            return Object.fromEntries(this.radios().filter((radio) => radio.checked).map((radio) => [radio.name, radio.value]));
        },

        /** The variations WooCommerce wrote into the form – or none, when it loads them on demand. */
        variations() {
            try {
                const variations = JSON.parse(this.form.dataset.product_variations);

                return Array.isArray(variations) ? variations : [];
            } catch {
                return [];
            }
        },

        /**
         * Not every combination of options exists. When the pill just chosen does
         * not go with the rest of the choice, the rest moves to the nearest
         * combination that does: every value of every option stays within reach,
         * and the page always shows something that can be bought.
         */
        settle(radio) {
            const variations = this.variations();

            this.note = '';

            // Loaded on demand: WooCommerce asks the server, and says so if nothing fits.
            if (variations.length === 0) {
                return;
            }

            const wanted = this.chosen();
            const settled = closest(variations.map((variation) => variation.attributes), wanted, [radio.name]);
            const moved = [];

            for (const other of this.radios()) {
                if (settled[other.name] === other.value && wanted[other.name] !== other.value) {
                    other.checked = true;
                    moved.push(`${other.dataset.group} ${other.dataset.label}`);
                }
            }

            if (moved.length > 0) {
                this.note = `Passend dazu gewählt: ${moved.join(', ')}.`;
            }
        },

        /**
         * Hands the choice on to the selects WooCommerce's script listens to, all
         * at once: one change at a time would pass through combinations that do not
         * exist, and that script empties a select whose value does not fit the others.
         */
        pass() {
            const chosen = this.chosen();
            let changed = null;

            for (const select of this.form.querySelectorAll('select[data-attribute_name]')) {
                const value = chosen[select.dataset.attribute_name];

                if (value === undefined || select.value === value) {
                    continue;
                }

                // That script keeps in a select only what goes with the other selects'
                // values, and rebuilds the list at every change.
                if (![...select.options].some((option) => option.value === value)) {
                    select.add(new Option(value, value));
                }

                select.value = value;
                changed = select;
            }

            changed?.dispatchEvent(new Event('change', { bubbles: true }));
        },

        /**
         * Shows the drawing for the chosen material or paper, marks its small
         * drawing below the stage, and prices the rows of the quantity for the
         * rest of the choice.
         */
        follow() {
            const chosen = this.chosen();
            const stage = this.$root.querySelector('[data-product-stage]');

            if (stage && stage.dataset.option && chosen[stage.dataset.option] !== undefined) {
                stage.querySelectorAll('[data-view]').forEach((view) => {
                    view.hidden = view.dataset.view !== chosen[stage.dataset.option];
                });

                this.$root.querySelectorAll('[data-thumb]').forEach((thumb) => {
                    thumb.toggleAttribute('data-current', thumb.dataset.thumb === chosen[stage.dataset.option]);
                });
            }

            this.price(chosen);
        },

        /**
         * What each quantity costs together with the rest of the choice, and so
         * much a piece – from the list of prices in the form (stiqon_variation_prices()).
         */
        price(chosen) {
            let prices = [];

            try {
                prices = JSON.parse(this.form.dataset.prices ?? '[]');
            } catch {
                prices = [];
            }

            for (const row of this.form.querySelectorAll('[data-style="quantity"] input[type="radio"][data-select]')) {
                const wanted = { ...chosen, [row.name]: row.value };
                const found = prices.find(([attributes]) => Object.entries(attributes)
                    .every(([name, value]) => value === '' || wanted[name] === undefined || wanted[name] === value));
                const amount = found ? found[1] : null;
                const label = row.closest('label');
                const price = label.querySelector('[data-option-price]');
                const piece = label.querySelector('[data-piece-price]');

                if (price) {
                    price.textContent = amount === null ? '' : this.money(amount);
                }

                if (piece) {
                    piece.textContent = amount === null ? '' : `${this.money(amount / Number(piece.dataset.pieces))} je Stück`;
                }
            }
        },
    }));
}
