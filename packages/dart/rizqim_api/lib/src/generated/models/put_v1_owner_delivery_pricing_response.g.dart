// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'put_v1_owner_delivery_pricing_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PutV1OwnerDeliveryPricingResponse _$PutV1OwnerDeliveryPricingResponseFromJson(
  Map<String, dynamic> json,
) => PutV1OwnerDeliveryPricingResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data159.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PutV1OwnerDeliveryPricingResponseToJson(
  PutV1OwnerDeliveryPricingResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
