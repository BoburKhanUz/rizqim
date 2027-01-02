// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_delivery_pricing_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerDeliveryPricingResponse _$GetV1OwnerDeliveryPricingResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerDeliveryPricingResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data176.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerDeliveryPricingResponseToJson(
  GetV1OwnerDeliveryPricingResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
