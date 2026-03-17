/**
 * VibeDrop Admin JavaScript
 *
 * Handles: CodeMirror initialization, file upload, live preview.
 */
(function($) {
    'use strict';

    var editor = null;
    var previewDebounce = null;

    /**
     * Initialize CodeMirror on the HTML editor textarea.
     */
    function initCodeEditor() {
        var textarea = document.getElementById('vibedrop-html-editor');
        if (!textarea) return;

        // Use WordPress's built-in CodeMirror setup
        if (typeof wp !== 'undefined' && wp.codeEditor) {
            var settings = wp.codeEditor.defaultSettings || {};
            settings.codemirror = $.extend({}, settings.codemirror, {
                mode: 'htmlmixed',
                lineNumbers: true,
                lineWrapping: true,
                indentUnit: 2,
                tabSize: 2,
                autoCloseTags: true,
                autoCloseBrackets: true,
                matchBrackets: true,
                matchTags: { bothTags: true },
                foldGutter: true,
                gutters: ['CodeMirror-linenumbers', 'CodeMirror-foldgutter'],
            });

            var instance = wp.codeEditor.initialize(textarea, settings);
            editor = instance.codemirror;

            // Auto-refresh preview on change (debounced)
            editor.on('change', function() {
                clearTimeout(previewDebounce);
                previewDebounce = setTimeout(function() {
                    // Don't auto-refresh — let user click the button
                }, 1000);
            });
        }
    }

    /**
     * Get the current HTML from the editor.
     */
    function getEditorContent() {
        if (editor) {
            return editor.getValue();
        }
        var textarea = document.getElementById('vibedrop-html-editor');
        return textarea ? textarea.value : '';
    }

    /**
     * Set the editor content.
     */
    function setEditorContent(html) {
        if (editor) {
            editor.setValue(html);
        } else {
            var textarea = document.getElementById('vibedrop-html-editor');
            if (textarea) textarea.value = html;
        }
    }

    /**
     * Handle file upload.
     */
    function initFileUpload() {
        var btn = document.getElementById('vibedrop-upload-btn');
        var input = document.getElementById('vibedrop-file-input');
        if (!btn || !input) return;

        btn.addEventListener('click', function() {
            input.click();
        });

        input.addEventListener('change', function() {
            var file = this.files[0];
            if (!file) return;

            var reader = new FileReader();
            reader.onload = function(e) {
                setEditorContent(e.target.result);
                input.value = ''; // Reset for re-upload
            };
            reader.readAsText(file);
        });
    }

    /**
     * Handle live preview via iframe (safe rendering in admin).
     */
    function initPreview() {
        var refreshBtn = document.getElementById('vibedrop-refresh-preview');
        if (!refreshBtn) return;

        refreshBtn.addEventListener('click', function() {
            renderPreview();
        });
    }

    /**
     * Render the preview.
     * Uses an iframe for safe admin preview — the scoped inline rendering
     * is used on the frontend. This is just for the admin to see what it looks like.
     */
    function renderPreview() {
        var container = document.getElementById('vibedrop-preview-container');
        if (!container) return;

        var html = getEditorContent();
        if (!html.trim()) {
            container.innerHTML = '<p class="vibedrop-preview-placeholder">Enter some HTML to preview.</p>';
            return;
        }

        var withTheme = document.getElementById('vibedrop-preview-theme');
        var useTheme = withTheme ? withTheme.checked : false;

        // Build the preview HTML
        var previewHtml = html;

        // If blend mode, inject theme CSS vars
        if (useTheme && typeof vibedropData !== 'undefined' && vibedropData.themeStyles) {
            var themeStyle = '<style>' + vibedropData.themeStyles + '</style>';
            var fontLinks = vibedropData.themeFonts || '';

            // Inject before </head> or at the beginning
            if (previewHtml.indexOf('</head>') !== -1) {
                previewHtml = previewHtml.replace('</head>', fontLinks + themeStyle + '</head>');
            } else {
                previewHtml = fontLinks + themeStyle + previewHtml;
            }
        }

        // Create an iframe for the preview
        container.innerHTML = '';
        var iframe = document.createElement('iframe');
        iframe.style.width = '100%';
        iframe.style.border = 'none';
        iframe.style.minHeight = '200px';
        iframe.setAttribute('sandbox', 'allow-scripts allow-same-origin');
        container.appendChild(iframe);

        // Write content to iframe
        var iframeDoc = iframe.contentDocument || iframe.contentWindow.document;
        iframeDoc.open();
        iframeDoc.write(previewHtml);
        iframeDoc.close();

        // Auto-resize iframe to content height
        function resizeIframe() {
            try {
                var body = iframeDoc.body;
                var html = iframeDoc.documentElement;
                var height = Math.max(
                    body.scrollHeight, body.offsetHeight,
                    html.clientHeight, html.scrollHeight, html.offsetHeight
                );
                iframe.style.height = Math.max(height, 200) + 'px';
            } catch (e) {
                iframe.style.height = '400px';
            }
        }

        // Resize after content loads
        iframe.addEventListener('load', function() {
            resizeIframe();
            // Resize again after a short delay for async content
            setTimeout(resizeIframe, 500);
            setTimeout(resizeIframe, 1500);
        });

        // Also try immediately
        setTimeout(resizeIframe, 100);
    }

    /**
     * Initialize everything when DOM is ready.
     */
    $(document).ready(function() {
        initCodeEditor();
        initFileUpload();
        initPreview();
    });

})(jQuery);
