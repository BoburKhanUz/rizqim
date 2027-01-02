// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_orders_uuid_payment_link_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OrdersUuidPaymentLinkResponse
_$PostV1OrdersUuidPaymentLinkResponseFromJson(Map<String, dynamic> json) =>
    PostV1OrdersUuidPaymentLinkResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data107.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1OrdersUuidPaymentLinkResponseToJson(
  PostV1OrdersUuidPaymentLinkResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
