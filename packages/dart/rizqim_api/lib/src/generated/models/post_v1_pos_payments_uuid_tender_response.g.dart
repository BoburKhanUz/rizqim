// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_pos_payments_uuid_tender_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1PosPaymentsUuidTenderResponse
_$PostV1PosPaymentsUuidTenderResponseFromJson(Map<String, dynamic> json) =>
    PostV1PosPaymentsUuidTenderResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data486.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1PosPaymentsUuidTenderResponseToJson(
  PostV1PosPaymentsUuidTenderResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
