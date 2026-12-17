jQuery(function ($) {
    'use strict';

    var audioContext = null;
    var soundSource = null;
    var isPlaying = false;
    var wantSound = false;
    var playToken = 0;
    var params = window.wc_new_order_popup_params || {};

    function ensureAudioContext() {
        var AudioContextClass = window.AudioContext || window.webkitAudioContext;
        if (!AudioContextClass) {
            return null;
        }
        if (!audioContext) {
            audioContext = new AudioContextClass();
        }
        if (audioContext.state === 'suspended' && typeof audioContext.resume === 'function') {
            audioContext.resume();
        }
        return audioContext;
    }

    function playSound() {
        wantSound = true;
        if (isPlaying || !params.sound_base64) {
            return;
        }

        var context = ensureAudioContext();
        if (!context) {
            return;
        }

        var token = ++playToken;
        isPlaying = true;

        fetch(params.sound_base64)
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('Unable to load alert sound');
                }
                return response.arrayBuffer();
            })
            .then(function (data) {
                return context.decodeAudioData(data);
            })
            .then(function (buffer) {
                if (token !== playToken || !wantSound) {
                    isPlaying = false;
                    return;
                }
                soundSource = context.createBufferSource();
                soundSource.buffer = buffer;
                soundSource.loop = true;
                soundSource.connect(context.destination);
                soundSource.onended = function () {
                    if (token === playToken) {
                        isPlaying = false;
                    }
                };
                soundSource.start(0);
            })
            .catch(function () {
                if (token === playToken) {
                    isPlaying = false;
                    soundSource = null;
                }
            });
    }

    function stopSound() {
        wantSound = false;
        playToken += 1;
        isPlaying = false;
        if (!soundSource) {
            return;
        }
        try {
            soundSource.onended = null;
            soundSource.stop();
            soundSource.disconnect();
        } catch (err) {
            // stop() throws if start() has not run yet.
        }
        soundSource = null;
    }

    function orderText(order) {
        var id = order && order.id != null ? String(order.id) : '';
        var total = order && order.total != null ? String(order.total) : '';
        var date = order && order.date != null ? String(order.date) : '';
        return 'Order #' + id + ' - Total: ' + total + ' - Date: ' + date;
    }

    function renderOrders(orders) {
        var list = document.getElementById('wc-new-order-list');
        if (!list || !orders || !orders.length) {
            return;
        }

        var popup = document.getElementById('wc-new-order-popup');
        var open = popup && popup.classList.contains('is-open');
        if (!open) {
            while (list.firstChild) {
                list.removeChild(list.firstChild);
            }
        }

        var seen = {};
        var existing = list.querySelectorAll('li[data-order-id]');
        var index;
        for (index = 0; index < existing.length; index++) {
            seen[existing[index].getAttribute('data-order-id')] = true;
        }

        orders.forEach(function (order) {
            var id = order && order.id != null ? String(order.id) : '';
            if (!id || seen[id]) {
                return;
            }
            seen[id] = true;
            var item = document.createElement('li');
            item.setAttribute('data-order-id', id);
            item.textContent = orderText(order);
            list.appendChild(item);
        });
    }

    function showPopup(orders) {
        var popup = document.getElementById('wc-new-order-popup');
        if (!popup) {
            return;
        }
        renderOrders(orders);
        popup.classList.add('is-open');
        // jQuery fadeIn() forces display:block and drops the flex centering.
        popup.style.display = 'flex';
        popup.setAttribute('aria-hidden', 'false');
        var closeButton = document.getElementById('wc-new-order-close');
        if (closeButton && typeof closeButton.focus === 'function') {
            closeButton.focus();
        }
        playSound();
    }

    function hidePopup() {
        var popup = document.getElementById('wc-new-order-popup');
        if (popup) {
            popup.classList.remove('is-open');
            popup.style.display = 'none';
            popup.setAttribute('aria-hidden', 'true');
        }
        stopSound();
    }

    function ordersScreenUrl() {
        if (params.orders_url) {
            return params.orders_url;
        }
        if (params.admin_url) {
            return params.admin_url + 'edit.php?post_type=shop_order';
        }
        return '';
    }

    $(document).on('click', '#wc-new-order-close', function (event) {
        event.preventDefault();
        hidePopup();
        var ordersUrl = ordersScreenUrl();
        if (ordersUrl) {
            window.location.assign(ordersUrl);
        }
    });

    // Browsers block audio until the merchant has interacted with wp-admin.
    $(document).one('pointerdown.wcNewOrderPopup keydown.wcNewOrderPopup', function () {
        ensureAudioContext();
        if (wantSound) {
            playSound();
        }
    });

    function pollOrders() {
        if (document.hidden || !params.ajax_url) {
            return;
        }

        var data = {
            action: 'wc_new_order_popup_check_orders'
        };
        var nonce = window.wc_new_order_popup_nonce || params.nonce;
        if (nonce) {
            data.nonce = nonce;
        }

        $.ajax({
            url: params.ajax_url,
            type: 'POST',
            dataType: 'json',
            data: data
        }).done(function (response) {
            if (!response || !response.success || !response.data || !response.data.length) {
                return;
            }
            showPopup(response.data);
        });
    }

    pollOrders();
    window.setInterval(pollOrders, 5000);
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            pollOrders();
        }
    });
});
