// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_pos_order_refunds_uuid_pay_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1PosOrderRefundsUuidPayResponse
_$PostV1PosOrderRefundsUuidPayResponseFromJson(Map<String, dynamic> json) =>
    PostV1PosOrderRefundsUuidPayResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data494.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1PosOrderRefundsUuidPayResponseToJson(
  PostV1PosOrderRefundsUuidPayResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
