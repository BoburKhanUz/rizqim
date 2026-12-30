// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_fiscal_receipts_uuid_manual_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerFiscalReceiptsUuidManualResponse
_$PostV1OwnerFiscalReceiptsUuidManualResponseFromJson(
  Map<String, dynamic> json,
) => PostV1OwnerFiscalReceiptsUuidManualResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data191.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1OwnerFiscalReceiptsUuidManualResponseToJson(
  PostV1OwnerFiscalReceiptsUuidManualResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
