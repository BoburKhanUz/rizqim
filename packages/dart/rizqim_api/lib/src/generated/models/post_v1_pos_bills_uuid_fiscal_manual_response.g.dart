// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_pos_bills_uuid_fiscal_manual_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1PosBillsUuidFiscalManualResponse
_$PostV1PosBillsUuidFiscalManualResponseFromJson(Map<String, dynamic> json) =>
    PostV1PosBillsUuidFiscalManualResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data399.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1PosBillsUuidFiscalManualResponseToJson(
  PostV1PosBillsUuidFiscalManualResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
