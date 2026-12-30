@extends('design_1.panel.layouts.panel')

@push('styles_top')
    <link rel="stylesheet" href="/assets/vendors/summernote/summernote-bs4.min.css">
    <style>
        .blog-post-modal-trigger { cursor: pointer; }
        .blog-post-modal-form {
            max-width: none;
            margin: 0;
        }
        .blog-post-modal-form__upload {
            border: 1.5px dashed #4b5563;
            border-radius: 14px;
            padding: 24px;
            min-height: 170px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-direction: column;
            background: #fff;
            position: relative;
            overflow: hidden;
        }
        .blog-post-modal-form__upload.has-preview {
            border-style: solid;
            padding: 0;
        }
        .blog-post-modal-form__upload-preview {
            width: 100%;
            height: 100%;
            min-height: 170px;
            object-fit: cover;
        }
        .blog-post-modal-form__upload-placeholder {
            text-align: center;
            color: #6b7280;
        }
        .blog-post-modal-form__upload-input {
            position: absolute;
            inset: 0;
            opacity: 0;
            cursor: pointer;
        }
        .blog-post-modal-form__upload-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 108px;
            height: 38px;
            border-radius: 999px;
            background: #6b7280;
            color: #fff;
            font-weight: 600;
            font-size: 14px;
            margin-top: 16px;
        }
        .blog-post-modal-form .note-editor.note-frame {
            border-radius: 16px;
            border-color: #1f2937;
        }
        .blog-post-modal-form .note-toolbar {
            border-bottom: 1px solid #e5e7eb;
            background: #fff;
        }
        .blog-post-modal-form .note-editing-area {
            min-height: 220px;
        }

        .blog-post-modal-form .note-editor .note-editing-area {
            overflow: auto;
        }

        .blog-post-modal-form .note-editor .note-editable img {
            width: auto !important;
            height: auto !important;
            max-width: none !important;
        }

        .blog-post-modal-form .select2-container {
            width: 100% !important;
        }

        .btn {
            background-color: #511D99;
            border-color: #511D99;

                    /* Add bg-white-editor class support for description field */
                    .blog-post-modal-form .bg-white-editor {
                        margin-top: 24px;
                    }
            color: #fff;
        }

        .btn:hover {
            background-color:#fff;
            border-color: #511D99;
            color: #511D99;
        }
        /* Summernote fontsize dropdown */
        .note-fontsize .dropdown-menu {
            min-width: 80px !important;
            padding: 4px 0 !important;
            display: none;
            flex-direction: column !important;
        }

        .note-fontsize .dropdown-menu.show {
            display: flex !important;
        }

        .note-fontsize .dropdown-menu li {
            width: 100% !important;
            height: auto !important;
            padding: 0 !important;
        }

        .note-fontsize .dropdown-menu li a {
            display: block !important;
            width: 100% !important;
            padding: 6px 16px !important;
            font-size: 14px !important;
            color: #374151 !important;
            text-align: left !important;
            white-space: nowrap;
        }

        .note-fontsize .dropdown-menu li a:hover {
            background-color: #f3f4f6 !important;
            color: #511D99 !important;
        }
    </style>
@endpush

@section('content')
    {{-- Page Header --}}
    <div class="d-flex align-items-center justify-content-between mb-20">
        <div>
            <h2 class="font-20 font-weight-bold">{{ trans('update.articles') }}</h2>
            <p class="font-14 text-gray-500 mt-4">{{ trans('update.view_blog_posts_and_related_statistics') }}</p>
        </div>
        @can('panel_blog_new_article')
            <a href="/panel/blog/new" class="btn d-flex align-items-center blog-post-modal-trigger" data-modal-title="{{ trans('update.create_a_post') }}">
                <x-iconsax-lin-add class="icons mr-8" width="16"/>
                {{ trans('update.new_post') }}
            </a>
        @endcan
    </div>

    {{-- Top Stats --}}
    @include('design_1.panel.blog.posts.lists.top_stats')

    {{-- Lists --}}
    @if(!empty($posts) and count($posts))
        <div id="tableListContainer" class="mt-24" data-view-data-path="/panel/blog">

            <div class="row js-table-body-lists">
                @foreach($posts as $postRow)
                    @include('design_1.panel.blog.posts.lists.table_items', ['post' => $postRow])
                @endforeach
            </div>

            {{-- Pagination --}}
            <div id="pagination" class="js-ajax-pagination" data-container-id="tableListContainer" data-container-items=".js-table-body-lists">
                {!! $pagination !!}
            </div>
        </div>
    @else
        @include('design_1.panel.includes.no-result',[
            'file_name' => 'blog_posts.svg',
            'title' => trans('update.blog_post_no_result'),
            'hint' => nl2br(trans('update.blog_post_no_result_hint')),
            'btn' => ['url' => '/panel/blog/new','text' => trans('update.create_a_post')]
        ])
    @endif

@endsection

@push('scripts_bottom')
    <script src="{{ getDesign1ScriptPath("get_view_data") }}"></script>
    <script src="/assets/vendors/summernote/summernote-bs4.min.js"></script>
    <script>
        (function ($) {
            'use strict';

            const editArticleTitle = @json(trans('public.edit') . ' ' . trans('update.blog_article'));
            const createArticleTitle = @json(trans('update.create_a_post'));
            const requestFailedText = @json(trans('public.request_failed'));

            function initBlogPostEditor($modal) {
                // const editorConfig = {
                //     dialogsInBody: true,
                //     tabsize: 2,
                //     height: 280,
                //     toolbar: [
                //         ['font', ['bold', 'italic', 'underline', 'strikethrough']],
                //         ['para', ['ul', 'ol', 'paragraph'], ['link', 'unlink'], ['picture', 'video']],
                //     ]
                // };
                const editorConfig = {
                    dialogsInBody: true,
                    tabsize: 2,
                    height: 420,
                    fontSizes: ['12', '14', '16', '18', '20', '24', '28', '32', '36', '48'],
                    toolbar: [
                        ['font', ['bold', 'italic', 'underline', 'strikethrough']],
                        ['fontsize', ['fontsize']],
                        ['table', ['table']],
                        ['para', ['ul', 'ol', 'paragraph'], ['link', 'unlink'], ['picture', 'video']],
                    ]
                };

                const descriptionEditorConfig = {
                    dialogsInBody: true,
                    tabsize: 2,
                    height: 150,
                    fontSizes: ['12', '14', '16', '18', '20', '24', '28', '32', '36', '48'],
                    toolbar: [
                        ['font', ['bold', 'italic', 'underline', 'strikethrough']],
                        ['fontsize', ['fontsize']],
                        ['para', ['ul', 'ol', 'paragraph'], ['link', 'unlink']],
                    ]
                };

                // Initialize content editor
                const $contentEditor = $modal.find('.js-blog-post-editor');
                if ($contentEditor.length && $.fn.summernote && !$contentEditor.next('.note-editor').length) {
                    $contentEditor.summernote({
                        ...editorConfig,
                        placeholder: $contentEditor.attr('placeholder')
                    });
                }

                // Initialize description editor
                const $descriptionEditor = $modal.find('.js-blog-post-editor-description');
                if ($descriptionEditor.length && $.fn.summernote && !$descriptionEditor.next('.note-editor').length) {
                    // $descriptionEditor.summernote({
                    //     ...editorConfig,
                    //     height: 150,
                    //     placeholder: $descriptionEditor.attr('placeholder')
                    // });
                    $descriptionEditor.summernote({
                        ...descriptionEditorConfig,
                        placeholder: $descriptionEditor.attr('placeholder')
                    });
                }
            }

            function bindImagePreview($scope) {
                $scope.find('.js-blog-post-image-input').off('change.blogPostPreview').on('change.blogPostPreview', function () {
                    const input = this;
                    const $wrapper = $(input).closest('.blog-post-modal-form__upload');
                    const $preview = $wrapper.find('.js-blog-post-image-preview');
                    const file = input.files && input.files[0];

                    if (!file) {
                        return;
                    }

                    const reader = new FileReader();
                    reader.onload = function (event) {
                        $preview.attr('src', event.target.result).removeClass('d-none');
                        $wrapper.addClass('has-preview');
                        $wrapper.find('.js-blog-post-upload-placeholder').addClass('d-none');
                    };
                    reader.readAsDataURL(file);
                });
            }

            function initRelatedPostsSelect($scope) {
                const $select = $scope.find('.js-blog-related-posts-select');

                if (!$select.length || !$.fn.select2) {
                    return;
                }

                $select.each(function () {
                    const $item = $(this);
                    const $swalModal = $item.closest('.swal2-popup');
                    const dropdownParent = $swalModal.length ? $swalModal : $scope;
                    const placeholderText = $item.data('placeholder') || '{{ trans('update.select_related_post') }}';

                    if ($item.hasClass('select2-hidden-accessible')) {
                        $item.select2('destroy');
                    }

                    $item.select2({
                        width: '100%',
                        closeOnSelect: false,
                        placeholder: placeholderText,
                        dropdownParent: dropdownParent,
                    });

                    $item.off('select2:open.blogRelated').on('select2:open.blogRelated', function () {
                        $('.select2-container--open').css('z-index', '99999');
                    });
                });
            }

            // Load bài viết theo category qua AJAX
            function loadRelatedPostsByCategory($scope, categoryId, selectedIds) {
                const $form = $scope.closest('form.js-blog-post-modal-form');
                const postId = $form.data('post-id') || '';
                const $select = $scope.find('.js-blog-related-posts-select');

                if (!categoryId) {
                    // Nếu chưa chọn category thì clear danh sách
                    if ($select.hasClass('select2-hidden-accessible')) {
                        $select.select2('destroy');
                    }
                    $select.empty().append(
                        $('<option>', {
                            value: '',
                            disabled: true,
                            text: '{{ trans('update.blog_post_no_result') }}'
                        })
                    );
                    initRelatedPostsSelect($scope);
                    return;
                }

                // Hiện loading
                $select.prop('disabled', true);

                $.ajax({
                    url: '/panel/blog/posts-by-category',
                    type: 'GET',
                    data: {
                        category_id: categoryId,
                        exclude_id: postId,
                    },
                    success: function (posts) {
                        if ($select.hasClass('select2-hidden-accessible')) {
                            $select.select2('destroy');
                        }

                        $select.empty();

                        if (!posts || posts.length === 0) {
                            $select.append(
                                $('<option>', {
                                    value: '',
                                    disabled: true,
                                    text: '{{ trans('update.blog_post_no_result') }}'
                                })
                            );
                        } else {
                            posts.forEach(function (post) {
                                const label = post.title + (post.author ? ' - ' + post.author : '');
                                const isSelected = Array.isArray(selectedIds) && selectedIds.includes(post.id);
                                $select.append(
                                    $('<option>', {
                                        value: post.id,
                                        selected: isSelected,
                                        text: label,
                                    })
                                );
                            });
                        }

                        initRelatedPostsSelect($scope);
                    },
                    error: function () {
                        if (typeof notify !== 'undefined') {
                            notify('danger', requestFailedText);
                        }
                    },
                    complete: function () {
                        $select.prop('disabled', false);
                    }
                });
            }

            // Lắng nghe thay đổi category
            $('body').on('change', '.js-blog-category-select', function () {
                const $scope = $(this).closest('.swal2-popup, .blog-post-modal-form');
                const categoryId = $(this).val();
                const $relatedSelect = $scope.find('.js-blog-related-posts-select');
                const currentSelectedIds = $relatedSelect.val()
                    ? $relatedSelect.val().map(Number)
                    : [];

                loadRelatedPostsByCategory($scope, categoryId, currentSelectedIds);
            });

            function clearBlogPostErrors($form) {
                $form.find('.is-invalid').removeClass('is-invalid');
                $form.find('.js-blog-post-error').text('');
            }

            function applyBlogPostErrors($form, errors) {
                Object.keys(errors || {}).forEach(function (field) {
                    const normalizedField = field.replace(/\.\d+$/, '');
                    const $field = $form.find('[name="' + field + '"]').add($form.find('[name="' + normalizedField + '"]')).add($form.find('[name="' + normalizedField + '[]"]'));
                    const $error = $form.find('.js-blog-post-error[data-field="' + normalizedField + '"]');

                    if ($field.length) {
                        $field.addClass('is-invalid');
                    }

                    if ($error.length) {
                        $error.text(errors[field][0]);
                    }
                });
            }

            $('body').on('click', 'a[href="/panel/blog/new"], a[href^="/panel/blog/"][href$="/edit"]', function (event) {
                event.preventDefault();

                const $trigger = $(this);
                const path = $trigger.attr('href');
                const title = $trigger.data('modal-title') || ($trigger.attr('href').endsWith('/edit') ? editArticleTitle : createArticleTitle);

                handleBasicModal(path, title, function (result, $body, $footer) {
                    $footer.html('&nbsp;');
                    initBlogPostEditor($body);
                    bindImagePreview($body);

                    // Lấy category và selected ids hiện tại khi modal mở
                    const $categorySelect = $body.find('.js-blog-category-select');
                    const initialCategoryId = $categorySelect.val();
                    const initialSelectedIds = $body.find('.js-blog-related-posts-select')
                        .find('option[selected]')
                        .map(function () { return Number($(this).val()); })
                        .get();

                    if (initialCategoryId) {
                        // Nếu đã có category (edit mode) thì load ngay theo category
                        loadRelatedPostsByCategory($body, initialCategoryId, initialSelectedIds);
                    } else {
                        // Nếu chưa có category (create mode) thì chỉ init select2
                        initRelatedPostsSelect($body);
                    }
                }, '', 'min(1140px, 96vw)');
            });

            $('body').on('submit', '.js-blog-post-modal-form', function (event) {
                event.preventDefault();

                const $form = $(this);
                const $submit = $form.find('.js-blog-post-submit');
                const formData = new FormData(this);

                clearBlogPostErrors($form);

                if ($submit.hasClass('loadingbar')) {
                    return;
                }

                $submit.addClass('loadingbar').prop('disabled', true);

                $.ajax({
                    url: $form.attr('action'),
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    success: function () {
                        Swal.close();
                        window.location.reload();
                    },
                    error: function (xhr) {
                        if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) {
                            applyBlogPostErrors($form, xhr.responseJSON.errors);
                            return;
                        }

                        if (typeof notify !== 'undefined') {
                            notify('danger', requestFailedText);
                        }
                    },
                    complete: function () {
                        $submit.removeClass('loadingbar').prop('disabled', false);
                    }
                });
            });
        })(jQuery);
    </script>
@endpush
