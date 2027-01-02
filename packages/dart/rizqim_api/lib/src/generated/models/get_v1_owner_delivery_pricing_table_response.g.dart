// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_delivery_pricing_table_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerDeliveryPricingTableResponse
_$GetV1OwnerDeliveryPricingTableResponseFromJson(Map<String, dynamic> json) =>
    GetV1OwnerDeliveryPricingTableResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: (json['data'] as List<dynamic>)
          .map((e) => Data178.fromJson(e as Map<String, dynamic>))
          .toList(),
    );

Map<String, dynamic> _$GetV1OwnerDeliveryPricingTableResponseToJson(
  GetV1OwnerDeliveryPricingTableResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
