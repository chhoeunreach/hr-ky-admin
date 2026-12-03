<script src="{{ asset('assets/vendors/tinymce/tinymce.min.js') }}"></script>

<style>
    .notice-description-content img {
        max-width: 100%;
        height: auto;
    }
</style>

<script>
    $(document).ready(function () {
        if ($('#noticeDescription').length && typeof tinymce !== 'undefined') {
            tinymce.init({
                selector: '#noticeDescription',
                height: Math.max(240, Math.min(400, window.innerHeight - 280)),
                min_height: 200,
                toolbar_mode: 'sliding',
                resize: true,
                menubar: false,
                branding: false,
                paste_data_images: true,
                automatic_uploads: true,
                images_upload_credentials: true,
                images_upload_url: '{{ route('admin.notices.upload-image') }}',
                convert_urls: false,
                relative_urls: false,
                remove_script_host: false,
                extended_valid_elements: 'img[src|alt|title|width|height|style|class],figure[class|style],figcaption[class|style]',
                plugins: [
                    'advlist', 'autolink', 'lists', 'link', 'image', 'charmap',
                    'anchor', 'searchreplace', 'visualblocks', 'code',
                    'fullscreen', 'insertdatetime', 'media', 'table', 'help', 'wordcount'
                ],
                toolbar: 'undo redo | blocks | bold italic underline | forecolor backcolor | alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | link image media table | removeformat code fullscreen',
                image_advtab: true,
                images_upload_handler: function (blobInfo) {
                    const formData = new FormData();
                    formData.append('file', blobInfo.blob(), blobInfo.filename());

                    return new Promise(function (resolve, reject) {
                        $.ajax({
                            url: '{{ route('admin.notices.upload-image') }}',
                            method: 'POST',
                            data: formData,
                            processData: false,
                            contentType: false,
                            success: function (response) {
                                if (response && response.location) {
                                    resolve(response.location);
                                    return;
                                }

                                reject('Image upload failed.');
                            },
                            error: function (xhr) {
                                const message = xhr.responseJSON && xhr.responseJSON.message
                                    ? xhr.responseJSON.message
                                    : 'Image upload failed.';
                                reject(message);
                            }
                        });
                    });
                },
                file_picker_types: 'image',
                file_picker_callback: function (callback, value, meta) {
                    if (meta.filetype !== 'image') {
                        return;
                    }

                    const input = document.createElement('input');
                    input.setAttribute('type', 'file');
                    input.setAttribute('accept', 'image/*');
                    input.onchange = function () {
                        const file = this.files[0];
                        const reader = new FileReader();

                        reader.onload = function () {
                            const id = 'notice-image-' + (new Date()).getTime();
                            const blobCache = tinymce.activeEditor.editorUpload.blobCache;
                            const base64 = reader.result.split(',')[1];
                            const blobInfo = blobCache.create(id, file, base64);
                            blobCache.add(blobInfo);
                            callback(blobInfo.blobUri(), { alt: file.name });
                        };

                        reader.readAsDataURL(file);
                    };
                    input.click();
                },
                content_style: 'body { font-family: Arial, sans-serif; font-size: 14px; } img { max-width: 100%; height: auto; }'
            });

            $('#notification').on('submit', function () {
                tinymce.triggerSave();
            });
        }

        $('#notice').select2({
            placeholder: "{{ __('notice.select_recipients_placeholder') }}",
            closeOnSelect: false,
            width: '100%'
        });

        $('#branch_id').select2({placeholder: @json(__('notice.branch_placeholder')), closeOnSelect: !$('#notification').length, width: '100%'});
        $('#department_ids, #office_time_id').select2({width: '100%', allowClear: true});


        const updateRecipientSummary = () => {
            const selected = $('#notice').val() || [];
            const available = $('#notice option:not(:disabled)').length;
            $('#noticeRecipientCount').text(@json(__('notice.selected_count')).replace(':count', selected.length));
            $('#checkbox').prop('checked', available > 0 && selected.length === available)
                .prop('indeterminate', selected.length > 0 && selected.length < available);
        };
        $('#notice').on('change', updateRecipientSummary);
        updateRecipientSummary();

        $.ajaxSetup({
            headers: {
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
            }
        });

        $(document).on('change', '.toggleStatus', function (event) {
            event.preventDefault();
            let status = $(this).prop('checked') === true ? 1 : 0;
            let href = $(this).attr('href');
            Swal.fire({
                title: '@lang('index.confirm_change_notice_status')',
                showDenyButton: true,
                confirmButtonText: `@lang('index.yes')`,
                denyButtonText: `@lang('index.no')`,
                padding:'10px 50px 10px 50px',
                allowOutsideClick: false
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = href;
                }else if (result.isDenied) {
                    (status === 0)? $(this).prop('checked', true) :  $(this).prop('checked', false)
                }
            })
        })

        $(document).on('click', '.delete', function (event) {
            event.preventDefault();
            let href = $(this).data('href');
            Swal.fire({
                title: '@lang('index.confirm_delete_notice')',
                showDenyButton: true,
                confirmButtonText: `@lang('index.yes')`,
                denyButtonText: `@lang('index.no')`,
                padding:'10px 50px 10px 50px',
                allowOutsideClick: false
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = href;
                }
            })
        })

        $(document).on('click', '.sendNotice', function (event) {
            event.preventDefault();
            let href = $(this).data('href');
            Swal.fire({
                title: '@lang('index.confirm_send_work_alert')',
                showDenyButton: true,
                confirmButtonText: `@lang('index.yes')`,
                denyButtonText: `@lang('index.no')`,
                padding:'10px 50px 10px 50px',
                allowOutsideClick: false
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = href;
                }
            })
        })

        $('body').on('click', '[data-notice-description]', function (event) {
            event.preventDefault();
            let url = $(this).data('href');
            $.get(url, function (data) {


                $('#addslider .modal-title').text(@json(__('index.notice_detail_modal_title', ['title' => '']))+': ' + data.data.title );
                $('#description').html(data.data.description);
                bootstrap.Modal.getOrCreateInstance(document.getElementById('addslider')).show();
            })
        }).trigger("change");

        $('.reset').click(function(event){
            event.preventDefault();
            $('#notice_receiver').val('');
            $('.fromDate').val('');
            $('.toDate').val('');
        });

        if ({{ \App\Helpers\AppHelper::ifDateInBsEnabled() ? 'true' : 'false' }} && $.fn.nepaliDatePicker) {
        $('#fromDate').nepaliDatePicker({
            language: "english",
            dateFormat: "MM/DD/YYYY",
            ndpYear: true,
            ndpMonth: true,
            ndpYearCount: 20,
            readOnlyInput: true,
            disableAfter: "2089-12-30",
        });

        $('#toDate').nepaliDatePicker({
            language: "english",
            dateFormat: "MM/DD/YYYY",
            ndpYear: true,
            ndpMonth: true,
            ndpYearCount: 20,
            readOnlyInput: true,
            disableAfter: "2089-12-30",
        });
        }
    });

    $(document).ready(function () {
        const isAdmin = {{ auth('admin')->check() ? 'true' : 'false' }};
        const defaultBranchId = {{ auth()->user()->branch_id ?? 'null' }};
        const branchId = "{{ $filterParameters['branch_id'] ?? null }}";

        // Ensure filter parameters are arrays and normalize to strings
        const filterEmployeeIds = JSON.parse('{!! json_encode($filterParameters['notice_receiver'] ?? []) !!}');
        let receiverUserIds = [];

        // Handle both array and non-array filter parameters
        if (filterEmployeeIds && filterEmployeeIds.length) {
            if (Array.isArray(filterEmployeeIds)) {
                receiverUserIds = filterEmployeeIds.map(String);
            } else {
                receiverUserIds = [String(filterEmployeeIds)].filter(Boolean);
            }
        } else if ({!! isset($noticeDetail) && !empty($receiverUserIds) ? 'true' : 'false' !!}) {
            // Use form employee IDs if no filter params
            receiverUserIds = {!! isset($noticeDetail) && !empty($receiverUserIds) ? json_encode($receiverUserIds) : '[]' !!}.map(String);
        }

        if ($('#notification').length) {
            receiverUserIds = @json(collect(old('receiver', []))->pluck('notice_receiver_id')->all()).map(String).concat(receiverUserIds);
        }

        let employeeLoadVersion = 0;
        const currentBranches = () => {
            if ($('#branch_id').length) return ($('#branch_id').val() || []).map(String);
            const fallback = $('#notice_default_branch_id').val() || defaultBranchId;
            return fallback ? [String(fallback)] : [];
        };
        const filterRecipientOptions = () => {
            const branchIds = currentBranches();
            ['#department_ids', '#office_time_id'].forEach(selector => {
                const $select = $(selector);
                if (!$select.length) return;
                $select.find('option').each(function () {
                    if (!this.value) return;
                    const visible = branchIds.includes(String($(this).data('branch-id')));
                    $(this).prop('disabled', !visible).toggle(visible);
                });
                $select.find('optgroup[data-branch-id]').each(function () {
                    $(this).toggle(branchIds.includes(String($(this).data('branch-id'))));
                });
                const validValues = $select.find('option:selected:not(:disabled)').map(function () { return this.value; }).get();
                $select.val(selector === '#department_ids' ? validValues : (validValues[0] || '')).trigger('change.select2');
            });
        };
        const loadEmployees = async (selectedBranchId) => {
            const version = ++employeeLoadVersion;
            const branchIds = [].concat(selectedBranchId || []).filter(Boolean);
            $('#notice').empty().trigger('change');
            $('#checkbox').prop('checked', false);
            if (!branchIds.length) return;

            try {
                const responses = await Promise.all(branchIds.map(id => $.ajax({
                    type: 'GET',
                    url: `{{ url('admin/get-branch-employee-data') }}/${encodeURIComponent(id)}`,
                    data: { department_ids: $('#department_ids').val() || [], office_time_id: $('#office_time_id').val() || '' },
                })));
                if (version !== employeeLoadVersion) return;
                const users = new Map();
                responses.forEach(response => (response.users || []).forEach(user => users.set(String(user.id), user)));
                users.forEach(user => {
                    const selected = receiverUserIds.includes(String(user.id));
                    $('#notice').append(new Option(user.name, user.id, selected, selected));
                });
                if (!users.size) $('#notice').append('<option disabled>{{ __("index.employee_not_found") }}</option>');
                $('#notice').trigger('change');
            } catch (error) {
                if (version !== employeeLoadVersion) return;
                $('#notice').append('<option disabled>{{ __("index.error_loading_employees") }}</option>');
            }
        };

        $('#department_ids, #office_time_id').on('change', async function () {
            receiverUserIds = ($('#notice').val() || []).map(String);
            const selectedBranches = currentBranches();
            await loadEmployees(selectedBranches);
        });

        const initializeDropdowns = async () => {
            let selectedBranchId;

            if (isAdmin) {
                // For filter form and edit form, use provided branch ID or default
                selectedBranchId = branchId || currentBranches();

                $('#branch_id').on('change', async () => {
                    const newBranchId = currentBranches();

                    // Only reset receiverUserIds if not in filter mode
                    receiverUserIds = ($('#notice').val() || []).map(String);

                    filterRecipientOptions();
                    await loadEmployees(newBranchId);
                });

                filterRecipientOptions();
                if (selectedBranchId) {
                    await loadEmployees(selectedBranchId);
                }
            } else {
                selectedBranchId = defaultBranchId;
                filterRecipientOptions();
                if (selectedBranchId) {
                    await loadEmployees(selectedBranchId);
                }
            }
        };

        // Handle "All Employees" checkbox
        $('#checkbox').on('change', function() {
            if(this.checked) {
                $('#notice option:not(:disabled)').prop('selected', true);
            } else {
                $('#notice option').prop('selected', false);
            }
            $('#notice').trigger('change');
        });

        // Initialize everything
        initializeDropdowns();
    });
</script>
