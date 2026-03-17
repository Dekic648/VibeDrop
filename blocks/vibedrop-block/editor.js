/**
 * VibeDrop Gutenberg Block — Editor Component
 *
 * Uses wp.element (React), wp.blocks, wp.blockEditor, wp.components
 * which are all provided by WordPress — no build step needed.
 */
(function () {
    'use strict';

    var el = wp.element.createElement;
    var useState = wp.element.useState;
    var useEffect = wp.element.useEffect;
    var useRef = wp.element.useRef;
    var registerBlockType = wp.blocks.registerBlockType;
    var useBlockProps = wp.blockEditor.useBlockProps;
    var InspectorControls = wp.blockEditor.InspectorControls;
    var PanelBody = wp.components.PanelBody;
    var SelectControl = wp.components.SelectControl;
    var TextControl = wp.components.TextControl;
    var Button = wp.components.Button;
    var Placeholder = wp.components.Placeholder;
    var DropZone = wp.components.DropZone;

    /**
     * The empty state — drop zone + paste button.
     */
    function EmptyState(props) {
        var onPaste = props.onPaste;
        var onFileDrop = props.onFileDrop;
        var inputRef = useRef(null);

        return el('div', { className: 'vibedrop-empty-state' },
            el(Placeholder, {
                icon: 'editor-code',
                label: 'VibeDrop',
                instructions: 'Paste your vibe-coded HTML or drop an .html file.',
            },
                el(DropZone, {
                    onFilesDrop: function (files) {
                        if (files.length > 0) {
                            var file = files[0];
                            if (file.name && (file.name.endsWith('.html') || file.name.endsWith('.htm'))) {
                                var reader = new FileReader();
                                reader.onload = function (e) {
                                    onFileDrop(e.target.result, file.name);
                                };
                                reader.readAsText(file);
                            }
                        }
                    },
                }),
                el('div', { className: 'vibedrop-empty-actions' },
                    el(Button, {
                        variant: 'primary',
                        onClick: function () {
                            // Open paste dialog
                            var code = window.prompt('Paste your HTML code:');
                            if (code && code.trim()) {
                                onPaste(code.trim());
                            }
                        },
                    }, 'Paste Code'),
                    el('span', { className: 'vibedrop-empty-or' }, 'or'),
                    el(Button, {
                        variant: 'secondary',
                        onClick: function () {
                            if (inputRef.current) inputRef.current.click();
                        },
                    }, 'Upload .html File'),
                    el('input', {
                        ref: inputRef,
                        type: 'file',
                        accept: '.html,.htm',
                        style: { display: 'none' },
                        onChange: function (e) {
                            var file = e.target.files[0];
                            if (!file) return;
                            var reader = new FileReader();
                            reader.onload = function (ev) {
                                onFileDrop(ev.target.result, file.name);
                            };
                            reader.readAsText(file);
                            e.target.value = '';
                        },
                    })
                )
            )
        );
    }

    /**
     * The filled state — live preview + toolbar.
     */
    function FilledState(props) {
        var html = props.html;
        var label = props.label;
        var onEdit = props.onEdit;
        var onReplace = props.onReplace;
        var onClear = props.onClear;
        var iframeRef = useRef(null);
        var containerRef = useRef(null);

        // Detect what we're dealing with
        var info = detectContent(html);

        // Render preview in iframe (safe in editor context)
        useEffect(function () {
            if (!iframeRef.current || !html) return;

            var iframe = iframeRef.current;
            var doc = iframe.contentDocument || iframe.contentWindow.document;
            doc.open();
            doc.write(html);
            doc.close();

            // Auto-resize
            function resize() {
                try {
                    var body = doc.body;
                    var docEl = doc.documentElement;
                    var height = Math.max(
                        body ? body.scrollHeight : 0,
                        body ? body.offsetHeight : 0,
                        docEl ? docEl.clientHeight : 0,
                        docEl ? docEl.scrollHeight : 0,
                        docEl ? docEl.offsetHeight : 0
                    );
                    iframe.style.height = Math.max(height, 100) + 'px';
                } catch (e) {
                    iframe.style.height = '300px';
                }
            }

            iframe.onload = function () {
                resize();
                setTimeout(resize, 300);
                setTimeout(resize, 1000);
            };
            setTimeout(resize, 100);
        }, [html]);

        return el('div', { className: 'vibedrop-filled-state', ref: containerRef },
            // Toolbar
            el('div', { className: 'vibedrop-block-toolbar' },
                el('span', { className: 'vibedrop-block-label' },
                    el('span', { className: 'dashicons dashicons-editor-code' }),
                    ' VibeDrop',
                    label ? ': ' + label : ''
                ),
                el('span', { className: 'vibedrop-block-info' }, info),
                el('div', { className: 'vibedrop-block-actions' },
                    el(Button, {
                        icon: 'edit',
                        label: 'Edit code',
                        onClick: onEdit,
                        size: 'small',
                    }),
                    el(Button, {
                        icon: 'update',
                        label: 'Replace code',
                        onClick: onReplace,
                        size: 'small',
                    }),
                    el(Button, {
                        icon: 'trash',
                        label: 'Remove',
                        onClick: function () {
                            if (window.confirm('Remove this VibeDrop block content?')) {
                                onClear();
                            }
                        },
                        size: 'small',
                        isDestructive: true,
                    })
                )
            ),

            // Preview iframe
            el('iframe', {
                ref: iframeRef,
                className: 'vibedrop-block-preview',
                sandbox: 'allow-scripts allow-same-origin',
                style: {
                    width: '100%',
                    border: 'none',
                    minHeight: '100px',
                    display: 'block',
                },
            })
        );
    }

    /**
     * Code editor modal (simple textarea overlay).
     */
    function CodeEditor(props) {
        var html = props.html;
        var onSave = props.onSave;
        var onCancel = props.onCancel;
        var textareaRef = useRef(null);
        var _useState = useState(html);
        var draft = _useState[0];
        var setDraft = _useState[1];

        return el('div', { className: 'vibedrop-code-editor-overlay' },
            el('div', { className: 'vibedrop-code-editor-modal' },
                el('div', { className: 'vibedrop-code-editor-header' },
                    el('span', null, 'Edit Code'),
                    el('div', null,
                        el(Button, {
                            variant: 'secondary',
                            onClick: onCancel,
                            style: { marginRight: '8px' },
                        }, 'Cancel'),
                        el(Button, {
                            variant: 'primary',
                            onClick: function () { onSave(draft); },
                        }, 'Save')
                    )
                ),
                el('textarea', {
                    ref: textareaRef,
                    className: 'vibedrop-code-editor-textarea',
                    value: draft,
                    onChange: function (e) { setDraft(e.target.value); },
                    spellCheck: false,
                })
            )
        );
    }

    /**
     * Detect content type for info display.
     */
    function detectContent(html) {
        if (!html) return '';
        var parts = [];

        // Check for React/JSX
        if (/import\s+.*from\s+['"]react['"]/.test(html) || /useState|useEffect/.test(html)) {
            parts.push('React');
        }
        if (/import\s+.*from\s+['"]vue['"]/.test(html) || /createApp/.test(html)) {
            parts.push('Vue');
        }

        // Count elements
        var styleCount = (html.match(/<style/gi) || []).length;
        var scriptCount = (html.match(/<script/gi) || []).length;
        if (/tailwindcss|tailwind/.test(html)) parts.push('Tailwind');
        if (styleCount > 0) parts.push(styleCount + ' style' + (styleCount > 1 ? 's' : ''));
        if (scriptCount > 0) parts.push(scriptCount + ' script' + (scriptCount > 1 ? 's' : ''));

        var lines = html.split('\n').length;
        parts.push(lines + ' lines');

        return parts.join(' · ');
    }

    /**
     * Main block edit component.
     */
    function VibedropEdit(props) {
        var attributes = props.attributes;
        var setAttributes = props.setAttributes;
        var blockProps = useBlockProps();

        var html = attributes.html;
        var styleMode = attributes.styleMode;
        var label = attributes.label;

        var _useStateEditing = useState(false);
        var isEditing = _useStateEditing[0];
        var setIsEditing = _useStateEditing[1];

        function handlePaste(code) {
            setAttributes({ html: code });
            // Auto-detect a label from the code
            if (!label) {
                var titleMatch = code.match(/<title>([^<]+)<\/title>/i);
                var h1Match = code.match(/<h[12][^>]*>([^<]+)<\/h/i);
                var autoLabel = titleMatch ? titleMatch[1] : (h1Match ? h1Match[1] : '');
                if (autoLabel) {
                    setAttributes({ label: autoLabel.trim() });
                }
            }
        }

        function handleFileDrop(code, filename) {
            setAttributes({ html: code });
            if (!label && filename) {
                setAttributes({ label: filename.replace(/\.(html|htm)$/i, '') });
            }
        }

        // Handle paste from clipboard on the block itself
        useEffect(function () {
            if (html) return; // Only when empty

            function onPasteEvent(e) {
                var block = document.querySelector('[data-vibedrop-paste-target="true"]');
                if (!block || !block.contains(e.target)) return;

                var text = e.clipboardData.getData('text/plain');
                if (text && (text.includes('<') || text.includes('import '))) {
                    e.preventDefault();
                    handlePaste(text);
                }
            }

            document.addEventListener('paste', onPasteEvent);
            return function () {
                document.removeEventListener('paste', onPasteEvent);
            };
        }, [html]);

        var content;
        if (!html) {
            content = el(EmptyState, {
                onPaste: handlePaste,
                onFileDrop: handleFileDrop,
            });
        } else {
            content = el(FilledState, {
                html: html,
                label: label,
                onEdit: function () { setIsEditing(true); },
                onReplace: function () {
                    var code = window.prompt('Paste new HTML code:');
                    if (code && code.trim()) {
                        handlePaste(code.trim());
                    }
                },
                onClear: function () {
                    setAttributes({ html: '', label: '' });
                },
            });
        }

        return el('div', Object.assign({}, blockProps, {
            'data-vibedrop-paste-target': !html ? 'true' : 'false',
        }),
            // Inspector (sidebar) controls
            el(InspectorControls, null,
                el(PanelBody, { title: 'Settings', initialOpen: true },
                    el(TextControl, {
                        label: 'Label',
                        value: label,
                        onChange: function (val) { setAttributes({ label: val }); },
                        help: 'Optional name for this snippet.',
                    }),
                    el(SelectControl, {
                        label: 'Style Mode',
                        value: styleMode,
                        options: [
                            { label: 'Blend — inherit theme styles', value: 'blend' },
                            { label: 'Standalone — use original styles', value: 'standalone' },
                        ],
                        onChange: function (val) { setAttributes({ styleMode: val }); },
                        help: styleMode === 'blend'
                            ? 'Buttons, inputs, and headings will match your theme.'
                            : 'Your code renders exactly as built, fully isolated.',
                    })
                ),
                html ? el(PanelBody, { title: 'Code', initialOpen: false },
                    el(Button, {
                        variant: 'secondary',
                        onClick: function () { setIsEditing(true); },
                        style: { width: '100%', justifyContent: 'center' },
                    }, 'Edit Code'),
                    el('p', { className: 'components-base-control__help', style: { marginTop: '8px' } },
                        html.split('\n').length + ' lines · ' +
                        (html.length / 1024).toFixed(1) + ' KB'
                    )
                ) : null
            ),

            // Main content
            content,

            // Code editor modal
            isEditing ? el(CodeEditor, {
                html: html,
                onSave: function (newHtml) {
                    setAttributes({ html: newHtml });
                    setIsEditing(false);
                },
                onCancel: function () { setIsEditing(false); },
            }) : null
        );
    }

    /**
     * Register the block.
     */
    registerBlockType('vibedrop/snippet', {
        edit: VibedropEdit,
        // No save — dynamic block rendered by PHP
        save: function () { return null; },
    });

})();
