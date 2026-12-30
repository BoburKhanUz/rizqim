// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_fiscal_receipts_uuid_rebuild_preview_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerFiscalReceiptsUuidRebuildPreviewResponse
_$GetV1OwnerFiscalReceiptsUuidRebuildPreviewResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerFiscalReceiptsUuidRebuildPreviewResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data192.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerFiscalReceiptsUuidRebuildPreviewResponseToJson(
  GetV1OwnerFiscalReceiptsUuidRebuildPreviewResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
