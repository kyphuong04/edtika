@php
    if (!empty($itemValue) and !is_array($itemValue)) {
        $itemValue = json_decode($itemValue, true);
    }
    $itemValue = is_array($itemValue) ? $itemValue : [];

    $isEnabled = !isset($itemValue['enabled']) || !empty($itemValue['enabled']);

    // Dữ liệu cũ chỉ có zalo_url -> điền sẵn vào ô Zalo OA để không mất cấu hình khi lưu lại
    $zaloOaValue = $itemValue['zalo_oa_id'] ?? '';
    if ($zaloOaValue === '' && !empty($itemValue['zalo_url']) && !preg_match('~^https?://(www\.)?zalo\.me/?$~i', trim($itemValue['zalo_url']))) {
        $zaloOaValue = $itemValue['zalo_url'];
    }
@endphp

<div class="tab-pane mt-3 fade" id="floating_support_cta" role="tabpanel" aria-labelledby="floating_support_cta-tab">
    <div class="row">
        <div class="col-12 col-md-8 col-lg-7">
            <form action="{{ getAdminPanelUrl() }}/settings/floating_support_cta" method="post">
                {{ csrf_field() }}
                <input type="hidden" name="page" value="general">

                <div class="form-group custom-switches-stacked mb-4">
                    <label class="custom-switch pl-0">
                        <input type="hidden" name="value[enabled]" value="0">
                        <input type="checkbox" name="value[enabled]" id="floatingSupportCtaEnabledSwitch" value="1" {{ $isEnabled ? 'checked="checked"' : '' }} class="custom-switch-input"/>
                        <span class="custom-switch-indicator"></span>
                        <label class="custom-switch-description mb-0 cursor-pointer" for="floatingSupportCtaEnabledSwitch">Bật widget Hỗ trợ (mascot Edti)</label>
                    </label>
                    <p class="font-12 text-gray-500 mb-0">Hiển thị nút "Hỗ trợ" kèm mascot Edti ở góc phải bên dưới trên các trang frontend. Kênh nào để trống sẽ được ẩn.</p>
                </div>

                <div class="form-group">
                    <label>Nhãn nút chính</label>
                    <input type="text" name="value[support_label]" class="form-control" value="{{ $itemValue['support_label'] ?? 'Hỗ trợ' }}" maxlength="20">
                </div>

                <h6 class="mt-4 mb-3 text-primary">Hotline</h6>

                <div class="form-group">
                    <label>Số điện thoại hotline</label>
                    <input type="text" name="value[contact_phone]" class="form-control @error('contact_phone') is-invalid @enderror" value="{{ old('value.contact_phone', $itemValue['contact_phone'] ?? '') }}" placeholder="Ví dụ: 0901234567 hoặc +84901234567" maxlength="20">
                    @error('contact_phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    <p class="font-12 text-gray-500 mt-1 mb-0">Bấm icon điện thoại sẽ hiện 2 lựa chọn: <strong>Gọi ngay</strong> (tel:) và <strong>Nhắn tin SMS</strong> (chỉ trên điện thoại; máy tính hiện nút sao chép số).</p>
                </div>

                <div class="form-group">
                    <label>Tin nhắn SMS soạn sẵn</label>
                    <textarea name="value[sms_body]" class="form-control @error('sms_body') is-invalid @enderror" rows="2" maxlength="160" placeholder="Tôi muốn tư vấn khóa học">{{ old('value.sms_body', $itemValue['sms_body'] ?? 'Tôi muốn tư vấn khóa học') }}</textarea>
                    @error('sms_body') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    <p class="font-12 text-gray-500 mt-1 mb-0">Tối đa 160 ký tự. Người dùng vẫn có thể sửa trước khi gửi.</p>
                </div>

                <h6 class="mt-4 mb-3 text-primary">Zalo OA</h6>

                <div class="form-group">
                    <label>Zalo OA ID</label>
                    <input type="text" name="value[zalo_oa_id]" class="form-control @error('zalo_oa_id') is-invalid @enderror" value="{{ old('value.zalo_oa_id', $zaloOaValue) }}" placeholder="Ví dụ: 1234567890123456789" maxlength="255">
                    @error('zalo_oa_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    <p class="font-12 text-gray-500 mt-1 mb-0">Nhập ID của Official Account, hệ thống tự tạo link <code>https://zalo.me/&lt;ID&gt;</code>. Có thể dán nguyên link zalo.me nếu muốn.</p>
                </div>

                <div class="form-group">
                    <label>Nhãn khi rê chuột (Zalo)</label>
                    <input type="text" name="value[zalo_label]" class="form-control" value="{{ $itemValue['zalo_label'] ?? 'Chat qua Zalo' }}" maxlength="40">
                </div>

                <h6 class="mt-4 mb-3 text-primary">Facebook Fanpage</h6>

                <div class="form-group">
                    <label>Tên người dùng / ID Fanpage</label>
                    <input type="text" name="value[facebook_page]" class="form-control @error('facebook_page') is-invalid @enderror" value="{{ old('value.facebook_page', $itemValue['facebook_page'] ?? '') }}" placeholder="Ví dụ: edtika.official" maxlength="255">
                    @error('facebook_page') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    <p class="font-12 text-gray-500 mt-1 mb-0">Bấm icon sẽ mở thẳng khung chat Messenger của Fanpage (<code>https://m.me/&lt;tên trang&gt;</code>). Có thể dán nguyên link nếu muốn trỏ tới trang khác.</p>
                </div>

                <div class="form-group">
                    <label>Nhãn khi rê chuột (Facebook)</label>
                    <input type="text" name="value[facebook_label]" class="form-control" value="{{ $itemValue['facebook_label'] ?? 'Nhắn tin Facebook' }}" maxlength="40">
                </div>

                <button type="submit" class="btn btn-primary">{{ trans('admin/main.save_change') }}</button>
            </form>
        </div>
    </div>
</div>
