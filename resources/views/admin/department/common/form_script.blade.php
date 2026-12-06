<script>
    $(document).ready(function () {
        const branchSelect = $('select#branch_id');

        if (branchSelect.length) {
            branchSelect.select2({
                width: '100%',
                placeholder: @json(__('index.select_branch')),
                allowClear: true,
                closeOnSelect: false
            });
        }

        const selectAllRealBranches = () => {
            const allValues = branchSelect.find('option').map(function () {
                const v = $(this).val();
                return (v && v !== '__all__') ? v : null;
            }).get().filter(Boolean);
            branchSelect.val(allValues).trigger('change');
        };

        branchSelect.on('select2:select', function (e) {
            if (e.params && e.params.data && e.params.data.id === '__all__') {
                selectAllRealBranches();
                branchSelect.select2('close');
            }
        });

        $('#btnSelectAllBranches').on('click', function () {
            selectAllRealBranches();
        });

        $('#btnClearAllBranches').on('click', function () {
            branchSelect.val(null).trigger('change');
        });

        const showBranchHeads = () => {
            const selectedValue = branchSelect.val();
            const branchIds = (Array.isArray(selectedValue) ? selectedValue : [selectedValue])
                .filter(v => Boolean(v) && v !== '__all__').map(String);

            $('.department-head-row').each(function () {
                const row = $(this);
                const selected = branchIds.includes(String(row.attr('data-branch-id')));
                const headSelect = row.find('.department-head-select');
                row.toggle(selected);
                headSelect.prop('disabled', !selected);

                if (selected && !headSelect.hasClass('select2-hidden-accessible')) {
                    headSelect.select2({
                        width: '100%',
                        minimumResultsForSearch: 0
                    });
                }
            });
            $('#departmentHeadBranchHint').toggle(branchIds.length === 0);
        };

        branchSelect.on('change', showBranchHeads);
        showBranchHeads();
    });
</script>
