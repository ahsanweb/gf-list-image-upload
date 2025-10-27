/**
 * Gravity Forms List Field Image Upload - Frontend JavaScript (Fixed Validation)
 */
jQuery(document).ready(function($) {
    
    if (typeof gfImageUpload === 'undefined' || !gfImageUpload.configs) {
        return;
    }
    
    const config = gfImageUpload;
    const configs = config.configs;
    const maxFileSize = config.maxFileSize;
    const orgfilesize = config.orgfilesize;
    const allowtypeorg = config.allowedTypes;
    const allowedTypes = config.allowedTypes.map(type => 'image/' + type.toLowerCase());
    const formId = config.formId;
    configs.forEach(function(fieldConfig) {
        initImageUploadField(fieldConfig);
    });
    
    function initImageUploadField(fieldConfig) {
        const fieldId = fieldConfig.field_id;
        const columnIndex = parseInt(fieldConfig.column);
        const cellClass = `.gfield_list_${fieldId}_cell${columnIndex}`;
        
        // Convert existing cells
        $(cellClass).each(function() {
            convertToImageUpload($(this), fieldConfig);
        });
        
        // Handle dynamic row additions with mutation observer
        const listContainer = document.querySelector(`#field_${formId}_${fieldId} .gfield_list_container`);
        if (listContainer) {
            const observer = new MutationObserver(function(mutations) {
                mutations.forEach(function(mutation) {
                    mutation.addedNodes.forEach(function(node) {
                        if (node.nodeType === 1 && $(node).hasClass('gfield_list_group')) {
                            const newCell = $(node).find(cellClass);
                            if (newCell.length && !newCell.hasClass('image-upload-converted')) {
                                setTimeout(function() {
                                    const textInput = newCell.find('input[type="text"]');
                                    if (textInput.length && !newCell.hasClass('image-upload-converted')) {
                                        convertToImageUpload(newCell, fieldConfig);
                                    }
                                }, 50);
                            }
                        }
                    });
                });
            });
            
            observer.observe(listContainer, { childList: true, subtree: true });
        }
        
        // Intercept add button click BEFORE Gravity Forms clones
        $(document).on('click', `#field_${formId}_${fieldId} .add_list_item`, function(e) {
            const lastRow = $(`#field_${formId}_${fieldId} .gfield_list_group`).last();
            const lastCell = lastRow.find(cellClass);
            
            if (lastCell.hasClass('image-upload-converted')) {
                const preview = lastCell.find('.gf-image-preview');
                const uploadBtn = lastCell.find('.upload-image-btn');
                const wasPreviewVisible = preview.is(':visible');
                const wasBtnVisible = uploadBtn.is(':visible');
                
                preview.hide();
                uploadBtn.hide();
                
                setTimeout(function() {
                    if (wasPreviewVisible) {
                        preview.show();
                    }
                    if (wasBtnVisible) {
                        uploadBtn.show();
                    }
                    
                    $(cellClass).each(function() {
                        if (!$(this).hasClass('image-upload-converted')) {
                            convertToImageUpload($(this), fieldConfig);
                        } else {
                            const input = $(this).find('input[type="text"]');
                            if (input.val() === '' || input.val() === null) {
                                $(this).find('.gf-image-preview').hide();
                                $(this).find('.gf-preview-image').attr('src', '');
                                $(this).find('.gf-image-info').empty();
                                $(this).find('.upload-image-btn').css('display', '').show();
                            }
                        }
                    });
                }, 100);
            }
        });
        
        setupDelegatedEvents(fieldId, fieldConfig);
    }
    
    function setupDelegatedEvents(fieldId, fieldConfig) {
        const fieldSelector = `#field_${formId}_${fieldId}`;
        
        $(document).on('click', `${fieldSelector} .upload-image-btn`, function(e) {
            e.preventDefault();
            const $cell = $(this).closest('td, .image-upload-converted');
            const $fileInput = $cell.find('.image-upload-input');
            $fileInput.trigger('click');
        });
        
        $(document).on('change', `${fieldSelector} .image-upload-input`, function() {
            const file = this.files[0];
            if (file) {
                const $cell = $(this).closest('td, .image-upload-converted');
                const previewContainer = $cell.find('.gf-image-preview-container');
                const originalInput = $cell.find('input[type="text"]');
                uploadImageToServer(file, previewContainer, originalInput, $cell, fieldConfig);
            }
        });
        
        $(document).on('click', `${fieldSelector} .gf-remove-image-btn`, function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            const $cell = $(this).closest('td, .image-upload-converted');
            const previewContainer = $cell.find('.gf-image-preview-container');
            const originalInput = $cell.find('input[type="text"]');
            const fileInput = $cell.find('.image-upload-input');
            
            removeImage(previewContainer, originalInput, fileInput, $cell, fieldConfig);
        });
        
        $(document).on('dragover', `${fieldSelector} .image-upload-converted`, function(e) {
            e.preventDefault();
            $(this).addClass('gf-drag-over');
        });
        
        $(document).on('dragleave', `${fieldSelector} .image-upload-converted`, function(e) {
            e.preventDefault();
            $(this).removeClass('gf-drag-over');
        });
        
        $(document).on('drop', `${fieldSelector} .image-upload-converted`, function(e) {
            e.preventDefault();
            const $cell = $(this);
            $cell.removeClass('gf-drag-over');
            
            const files = e.originalEvent.dataTransfer.files;
            if (files.length > 0) {
                const previewContainer = $cell.find('.gf-image-preview-container');
                const originalInput = $cell.find('input[type="text"]');
                uploadImageToServer(files[0], previewContainer, originalInput, $cell, fieldConfig);
            }
        });
    }
    
    function convertToImageUpload(cell, fieldConfig) {
        const originalInput = cell.find('input[type="text"]');
        const fieldId = fieldConfig.field_id;
        
        const existingValue = originalInput.val() || '';
        
        if (cell.hasClass('image-upload-converted')) {
            if (!existingValue || existingValue.trim() === '') {
                cell.find('.gf-image-preview').hide();
                cell.find('.gf-preview-image').attr('src', '');
                cell.find('.gf-image-info').empty();
                cell.find('.upload-image-btn').show();
            }
            return;
        }
        
        cell.find('.image-upload-input').remove();
        cell.find('.upload-image-btn').remove();
        cell.find('.gf-image-preview-container').remove();
        
        cell.addClass('image-upload-converted');
        cell.attr('data-original-value', existingValue);
        
        const uniqueId = 'img_' + fieldId + '_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
        cell.attr('data-upload-id', uniqueId);
        
        const fileInput = $(`
            <input type="file" 
                   class="image-upload-input" 
                   accept="${allowedTypes.join(',')}" 
                   data-field-id="${fieldId}"
                   data-upload-id="${uniqueId}"
                   style="display: none;">
        `);
        
        const uploadButton = $(`
            <button type="button" class="upload-image-btn gf-button">
                ${config.strings.chooseImage}
            </button>
        `);
        
        const previewContainer = $(`
            <div class="gf-image-preview-container">
                <div class="gf-image-preview" style="display: none; width: 300px;height: 150px;">
                    <img src="" alt="Preview" class="gf-preview-image">
                    <button type="button" class="gf-remove-image-btn" style="position: absolute;z-index: 99999999;margin-left: -48px;">${config.strings.remove}</button>
                </div>
            </div>
        `);
        // Add tooltip icon for "Logo Image" column when converting to image upload
        // If this is the Logo Image column in the list header, add a tooltip icon next to the label
        // This runs for each cell, so only add the tooltip once to the header for that field
        if (
            cell.closest('.gfield').length > 0 &&
            cell.data('label') &&
            cell.data('label').toLowerCase().includes('logo image')
        ) {
            // Find the header for this column if not already present
            const gfield = cell.closest('.gfield');
            const headerRow = gfield.find('.gfield_list_header.gform-grid-row');
            // Find header label for column 2 ("Logo Image")
            const colHeaders = headerRow.find('.gfield_header_item, .gform-field-label');
            colHeaders.each(function() {
                const $header = $(this);
                // Don't insert more than one tooltip!
                if (
                    $header.text().trim().toLowerCase() === cell.data('label').toLowerCase()
                    && $header.find('.gform-tooltip-icon').length === 0
                ) {
                    // Tooltip HTML
                    const tooltip = $(`
                        <span class="gform-tooltip-icon edge-case">
                            <span class="gform-tooltip-icon-inner" style="margin-left: 7px; background: #ffe066; color: #222; border-radius: 50%; display: inline-block; width: 16px; height: 16px; text-align: center; line-height: 16px; font-weight: bold;">?</span>
                            <div class="gform-tooltip-content">Accepted file types: ${allowtypeorg.join(',')}, Max. file size: ${orgfilesize} MB.</div>
                        </span>
                    `);
                    $header.append(tooltip);

                   
                }
            });
        }
        
        originalInput.hide();
        cell.append(fileInput);
        cell.append(uploadButton);
        cell.append(previewContainer);
        
        if (existingValue && existingValue.trim() !== '' && existingValue.startsWith('http')) {
            restoreUploadedImage(cell, existingValue, fieldConfig);
        } else {
            uploadButton.show();
        }
    }
    
    function uploadImageToServer(file, previewContainer, originalInput, cell, fieldConfig) {
        if (!allowedTypes.includes(file.type)) {
            alert(config.strings.invalidType);
            return;
        }
        
        if (file.size > maxFileSize) {
            alert(config.strings.fileTooLarge);
            return;
        }
        
        const uploadButton = cell.find('.upload-image-btn');
        const originalText = uploadButton.text();
        uploadButton.text('Uploading...').prop('disabled', true);
        
        const formData = new FormData();
        formData.append('action', 'gf_upload_list_image');
        formData.append('nonce', config.nonce);
        formData.append('file', file);
        formData.append('field_id', fieldConfig.field_id);
        formData.append('form_id', formId);
        
        $.ajax({
            url: config.ajaxUrl,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(response) {
                uploadButton.text(originalText).prop('disabled', false);
                
                if (response.success && response.data.url) {
                    displayPreview(previewContainer, response.data, originalInput);
                    originalInput.val(response.data.url);
                } else {
                    alert(response.data?.message || 'Upload failed. Please try again.');
                }
            },
            error: function() {
                uploadButton.text(originalText).prop('disabled', false);
                alert('Upload failed. Please try again.');
            }
        });
    }
    
    function displayPreview(previewContainer, data, originalInput) {
        const preview = previewContainer.find('.gf-image-preview');
        const img = preview.find('.gf-preview-image');
        const info = preview.find('.gf-image-info');
        
        const cell = previewContainer.closest('td, .image-upload-converted');
        const uploadButton = cell.find('.upload-image-btn');
        
        img.attr('src', data.url);
        
        let infoHtml = '';
        if (data.filename) {
            infoHtml += `<div class="gf-file-name">${data.filename}</div>`;
        }
        if (data.filesize) {
            infoHtml += `<div class="gf-file-size">${formatFileSize(data.filesize)}</div>`;
        }
        if (data.width && data.height) {
            infoHtml += `<div class="gf-file-dimensions">${data.width} × ${data.height}px</div>`;
        }
        
        info.html(infoHtml);
        preview.fadeIn(300);
        uploadButton.hide();
    }
    
    function removeImage(previewContainer, originalInput, fileInput, cell, fieldConfig) {
        const preview = previewContainer.find('.gf-image-preview');
        const imageUrl = originalInput.val();
        const uploadButton = cell.find('.upload-image-btn');
        
        if (imageUrl && imageUrl.startsWith('http')) {
            $.post(config.ajaxUrl, {
                action: 'gf_delete_list_image',
                nonce: config.nonce,
                image_url: imageUrl
            });
        }
        
        preview.fadeOut(300, function() {
            preview.find('.gf-preview-image').attr('src', '');
            preview.find('.gf-image-info').empty();
            uploadButton.fadeIn(200);
        });
        
        originalInput.val('');
        fileInput.val('');
    }
    
    function restoreUploadedImage(cell, imageUrl, fieldConfig) {
        if (!imageUrl || !imageUrl.startsWith('http')) return;
        
        const preview = cell.find('.gf-image-preview');
        const img = preview.find('.gf-preview-image');
        const info = preview.find('.gf-image-info');
        const uploadButton = cell.find('.upload-image-btn');
        
        img.attr('src', imageUrl);
        info.html('<div class="gf-file-name">Uploaded Image</div>');
        preview.show();
        uploadButton.hide();
    }
    
    function formatFileSize(bytes) {
        if (bytes === 0) return '0 Bytes';
        const k = 1024;
        const sizes = ['Bytes', 'KB', 'MB', 'GB'];
        const i = Math.floor(Math.log(bytes) / Math.log(k));
        return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
    }
    
    // FIXED VALIDATION - Attach to next/submit buttons with proper event delegation
    $(document).on('click', `#gform_${formId} .gform_next_button, #gform_${formId} .gform_button[type="submit"]`, function(e) {
        if (!validateAllListFields()) {
            e.preventDefault();
            e.stopPropagation();
            
            // Scroll to first error
            const firstError = $(`#gform_${formId} .gfield_list_cell_error:first`);
            if (firstError.length) {
                $('html, body').animate({
                    scrollTop: firstError.offset().top - 100
                }, 500);
            }
            
            return false;
        }
    });
    
    // Validate all list fields
    function validateAllListFields() {
        let isValid = true;
        
        configs.forEach(function(fieldConfig) {
            if (!validateListField(fieldConfig)) {
                isValid = false;
            }
        });
        
        return isValid;
    }
    
    // Validate a single list field
    function validateListField(fieldConfig) {
        const fieldId = fieldConfig.field_id;
        const columnIndex = parseInt(fieldConfig.column);
        const fieldSelector = `#field_${formId}_${fieldId}`;
        const field = $(fieldSelector);
        
        if (field.length === 0) return true;
        
        // Remove previous errors
        field.find('.gfield_list_row_error').remove();
        field.find('td').removeClass('gfield_list_cell_error');
        field.removeClass('gfield_error');
        
        // Check if field is required
        const isRequired = field.hasClass('gfield_contains_required');
        
        if (!isRequired) {
            return true;
        }
        
        const rows = field.find('.gfield_list_group');
        const invalidRows = [];
        
        rows.each(function(index) {
            const row = $(this);
            const cells = row.find('td');
            
            // Check if row has any data across all columns
            let hasAnyData = false;
            cells.each(function() {
                const input = $(this).find('input[type="text"]');
                if (input.val() && input.val().trim() !== '') {
                    hasAnyData = true;
                }
            });
            
            // If row has data, validate each cell INCLUDING the image column
            if (hasAnyData) {
                cells.each(function(cellIndex) {
                    const cell = $(this);
                    const input = cell.find('input[type="text"]');
                    const inputValue = input.val() || '';
                    
                    // For image upload columns, check if image is uploaded
                    const isImageColumn = cell.hasClass('image-upload-converted') || cell.find('.image-upload-input').length > 0;
                    
                    let isEmpty = false;
                    
                    if (isImageColumn) {
                        // For image columns, check if preview is visible (means image is uploaded)
                        const hasImage = cell.find('.gf-image-preview:visible').length > 0;
                        isEmpty = !hasImage;
                    } else {
                        // For regular columns, check text input
                        isEmpty = inputValue.trim() === '';
                    }
                    
                    // Check if cell is empty
                    if (isEmpty) {
                        cell.addClass('gfield_list_cell_error');
                        invalidRows.push({
                            rowNum: index + 1,
                            colName: fieldConfig.field_label || `Column ${cellIndex + 1}`
                        });
                    }
                });
            }
        });
        
        if (invalidRows.length > 0) {
            let errorHtml = '<div class="gfield_list_row_error validation_message" style="color: #d32f2f; padding: 10px; margin: 10px 0; background: #ffebee; border-left: 4px solid #d32f2f;"><strong>Please fix the following:</strong><ul style="margin: 5px 0; padding-left: 20px;">';
            
            invalidRows.forEach(function(error) {
                errorHtml += `<li>Row ${error.rowNum} - ${error.colName} is empty</li>`;
            });
            
            errorHtml += '</ul></div>';
            
            field.find('.gfield_label').after(errorHtml);
            field.addClass('gfield_error');
            
            return false;
        }
        
        return true;
    }
    
    // Re-validate on form re-render
    $(document).on('gform_post_render', function(event, form_id) {
        if (form_id == formId) {
            configs.forEach(function(fieldConfig) {
                const cellClass = `.gfield_list_${fieldConfig.field_id}_cell${fieldConfig.column}`;
                $(cellClass).each(function() {
                    if (!$(this).hasClass('image-upload-converted')) {
                        convertToImageUpload($(this), fieldConfig);
                    }
                });
            });
        }
    });
    
});