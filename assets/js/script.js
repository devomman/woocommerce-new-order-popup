jQuery(function($) {
    const params = window.wc_new_order_popup_params || {};

    if (!params.ajax_url) {
        return;
    }

    let audioContext;
    let audioElement;
    let previewAudioElement;
    let soundSource;
    let toneTimer;
    let isPlaying = false;
    let audioUnlocked = false;
    let pendingSound = false;
    let activePopupOrderIds = [];
    const notificationsEnabled = parseInt(params.enabled, 10) === 1;
    const pollInterval = Math.max(parseInt(params.poll_interval, 10) || 5000, 5000);

    function getAudioContext() {
        if (!window.AudioContext && !window.webkitAudioContext) {
            return null;
        }

        if (!audioContext) {
            audioContext = new (window.AudioContext || window.webkitAudioContext)();
        }

        return audioContext;
    }

    function getAudioElement() {
        if (!audioElement) {
            audioElement = new Audio(params.sound_base64 || '');
            audioElement.loop = true;
            audioElement.preload = 'auto';
        }

        return audioElement;
    }

    function setSoundUnlockVisible(isVisible) {
        $('#wc-new-order-popup-sound-unlock').toggleClass('is-visible', !!isVisible);
    }

    function setPreviewStatus(message) {
        $('#wc-new-order-popup-preview-status').text(message || '');
    }

    function getPreviewSoundSource() {
        const customSound = $.trim($('#wc_new_order_popup_sound_base64').val() || '').replace(/\s+/g, '');

        if (customSound) {
            return isAudioDataUri(customSound) ? customSound : '';
        }

        const fallback = params.default_sound_base64 || params.sound_base64 || '';

        return isAudioDataUri(fallback) ? fallback : '';
    }

    function stopPreviewSound() {
        if (previewAudioElement) {
            previewAudioElement.pause();
            previewAudioElement.currentTime = 0;
        }
    }

    function playFallbackTone() {
        const context = getAudioContext();

        if (!context) {
            return false;
        }

        const oscillator = context.createOscillator();
        const gain = context.createGain();

        oscillator.type = 'sine';
        oscillator.frequency.setValueAtTime(880, context.currentTime);
        gain.gain.setValueAtTime(0.0001, context.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.18, context.currentTime + 0.03);
        gain.gain.exponentialRampToValueAtTime(0.0001, context.currentTime + 0.22);
        oscillator.connect(gain);
        gain.connect(context.destination);
        oscillator.start();
        oscillator.stop(context.currentTime + 0.24);

        return true;
    }

    function playFallbackLoop() {
        if (!playFallbackTone()) {
            isPlaying = false;
            pendingSound = true;
            setSoundUnlockVisible(true);
            return;
        }

        isPlaying = true;
        toneTimer = window.setInterval(playFallbackTone, 1400);
    }

    function unlockSound() {
        const audio = getAudioElement();

        if (!audio || !audio.src) {
            setSoundUnlockVisible(false);
            return;
        }

        audio.loop = false;
        audio.muted = false;
        audio.currentTime = 0;

        const playPromise = audio.play();

        if (playPromise && $.isFunction(playPromise.then)) {
            playPromise.then(function() {
                audioUnlocked = true;
                setSoundUnlockVisible(false);

                window.setTimeout(function() {
                    if (!isPlaying) {
                        audio.pause();
                        audio.currentTime = 0;
                    }

                    if (pendingSound) {
                        pendingSound = false;
                        playSound();
                    }
                }, 260);
            }).catch(function() {
                audioUnlocked = false;
                setSoundUnlockVisible(true);
            });

            return;
        }

        audioUnlocked = true;
        setSoundUnlockVisible(false);
    }

    function playSound() {
        if (isPlaying) {
            return;
        }

        isPlaying = true;

        if (params.sound_base64) {
            const audio = getAudioElement();
            audio.loop = true;
            audio.muted = false;
            audio.currentTime = 0;

            const playPromise = audio.play();

            if (playPromise && $.isFunction(playPromise.then)) {
                playPromise.then(function() {
                    audioUnlocked = true;
                    setSoundUnlockVisible(false);
                }).catch(function() {
                    isPlaying = false;
                    pendingSound = true;
                    setSoundUnlockVisible(true);
                    playFallbackLoop();
                });

                return;
            }

            audioUnlocked = true;
            setSoundUnlockVisible(false);

            return;
        }

        playFallbackLoop();
    }

    function stopSound() {
        if (audioElement) {
            audioElement.pause();
            audioElement.currentTime = 0;
        }

        if (soundSource) {
            soundSource.stop();
            soundSource.disconnect();
            soundSource = null;
        }

        if (toneTimer) {
            window.clearInterval(toneTimer);
            toneTimer = null;
        }

        isPlaying = false;
    }

    function playPreviewSound() {
        const $button = $('#wc-new-order-popup-preview-sound');
        const previewSource = getPreviewSoundSource();

        stopPreviewSound();
        setPreviewStatus('');

        if (!previewSource) {
            if (playFallbackTone()) {
                setPreviewStatus(params.preview_finished_text || 'Preview played.');
            } else {
                setPreviewStatus(params.preview_unavailable_text || 'Sound preview is unavailable in this browser.');
            }

            return;
        }

        previewAudioElement = new Audio(previewSource);
        previewAudioElement.loop = false;
        previewAudioElement.preload = 'auto';
        $button.prop('disabled', true);

        const finishPreview = function(message) {
            $button.prop('disabled', false);
            setPreviewStatus(message);
        };

        previewAudioElement.addEventListener('ended', function() {
            finishPreview(params.preview_finished_text || 'Preview finished.');
        }, { once: true });

        previewAudioElement.addEventListener('error', function() {
            finishPreview(params.preview_error_text || 'Sound could not play. Check the base64 format.');
        }, { once: true });

        const playPromise = previewAudioElement.play();

        if (playPromise && $.isFunction(playPromise.then)) {
            playPromise.then(function() {
                setPreviewStatus(params.preview_playing_text || 'Playing preview...');
            }).catch(function() {
                finishPreview(params.preview_error_text || 'Sound could not play. Check the base64 format.');
            });

            return;
        }

        setPreviewStatus(params.preview_playing_text || 'Playing preview...');
    }

    $('#wc-new-order-popup-sound-unlock').on('click', function(event) {
        event.preventDefault();
        unlockSound();
    });

    $('#wc-new-order-popup-preview-sound').on('click', function(event) {
        event.preventDefault();
        playPreviewSound();
    });

    if (!notificationsEnabled) {
        return;
    }

    function markOrdersViewed(orderIds, callback) {
        const cleanOrderIds = $.map(orderIds || [], function(orderId) {
            return parseInt(orderId, 10) || null;
        });

        if (!cleanOrderIds.length) {
            if ($.isFunction(callback)) {
                callback();
            }
            return;
        }

        $.post(params.ajax_url, {
            action: params.mark_action,
            security: params.nonce,
            order_ids: cleanOrderIds
        }).always(function() {
            if ($.isFunction(callback)) {
                callback();
            }
        });
    }

    function plainText(value) {
        if (value == null) {
            return '';
        }

        return String(value);
    }

    function safeOrderUrl(url) {
        const value = plainText(url).replace(/^\s+/, '');

        if (!value || /^(javascript|data):/i.test(value)) {
            return '';
        }

        return value;
    }

    function isAudioDataUri(value) {
        return typeof value === 'string' && /^data:audio\//i.test(value);
    }

    function renderPopupOrders(orders) {
        const $list = $('#wc-new-order-list').empty();
        activePopupOrderIds = [];

        $.each(orders, function(index, order) {
            const orderId = parseInt(order && order.id, 10);

            if (!orderId) {
                return;
            }

            activePopupOrderIds.push(orderId);

            const $link = $('<a/>', {
                class: 'wc-new-order-popup-order-link',
                href: safeOrderUrl(order.edit_url) || '#',
                text: plainText(order.title),
                'data-order-id': orderId
            });

            const $customer = $('<span/>', {
                class: 'wc-new-order-popup-order-customer',
                text: plainText(order.customer)
            });

            const $meta = $('<div/>', { class: 'wc-new-order-popup-order-meta' })
                .append($('<span/>', { class: 'wc-new-order-popup-order-status', text: plainText(order.status) }))
                .append($('<span/>', { class: 'wc-new-order-popup-order-total', text: plainText(order.total) }))
                .append($('<span/>', { class: 'wc-new-order-popup-order-time', text: plainText(order.time) }));

            $('<li/>', { class: 'wc-new-order-popup-order' })
                .append($('<div/>', { class: 'wc-new-order-popup-order-main' }).append($link).append($customer))
                .append($meta)
                .appendTo($list);
        });

        $('#wc-new-order-popup').css('display', 'flex').hide().fadeIn(160);
        playSound();
    }

    function refreshDashboard() {
        const $dashboard = $('#wc-new-order-popup-dashboard');

        if (!$dashboard.length) {
            return;
        }

        $.post(params.ajax_url, {
            action: params.dashboard_action,
            security: params.nonce
        }, function(response) {
            if (response.success && response.data.html) {
                $dashboard.html(response.data.html);
            }
        });
    }

    function checkOrders() {
        $.post(params.ajax_url, {
            action: params.check_action,
            security: params.nonce
        }, function(response) {
            if (response.success && response.data.orders && response.data.orders.length) {
                renderPopupOrders(response.data.orders);
            }
        });
    }

    $(document).on('click', '.wc-new-order-popup-order-link', function(event) {
        const link = this;
        const href = link.href || $(link).attr('href') || '';
        const orderId = $(this).data('order-id');

        if (event.which === 2 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        if (!orderId || !href || href === '#') {
            return;
        }

        event.preventDefault();
        $(this).closest('li').addClass('is-viewed');
        markOrdersViewed([orderId], function() {
            window.location.href = href;
        });
    });

    $(document).on('click', '.wc-new-order-popup-mark-all', function(event) {
        event.preventDefault();

        const orderIds = String($(this).data('order-ids') || '')
            .split(',')
            .filter(Boolean);

        markOrdersViewed(orderIds, refreshDashboard);
    });

    $('#wc-new-order-mark-viewed').on('click', function() {
        markOrdersViewed(activePopupOrderIds, function() {
            $('#wc-new-order-popup').fadeOut(160);
            stopSound();
            refreshDashboard();
        });
    });

    $('#wc-new-order-close').on('click', function() {
        markOrdersViewed(activePopupOrderIds, function() {
            stopSound();
            window.location.href = params.orders_url || params.admin_url + 'edit.php?post_type=shop_order';
        });
    });

    refreshDashboard();
    checkOrders();
    setSoundUnlockVisible(!audioUnlocked);
    window.setInterval(function() {
        checkOrders();
        refreshDashboard();
    }, pollInterval);
});