// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_owner_delivery_pricing_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1OwnerDeliveryPricingRequestBody _$V1OwnerDeliveryPricingRequestBodyFromJson(
  Map<String, dynamic> json,
) => V1OwnerDeliveryPricingRequestBody(
  mode: json['mode'] == null ? null : Mode3.fromJson(json['mode'] as String?),
  branches: (json['branches'] as List<dynamic>?)
      ?.map((e) => Branches5.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$V1OwnerDeliveryPricingRequestBodyToJson(
  V1OwnerDeliveryPricingRequestBody instance,
) => <String, dynamic>{'mode': instance.mode, 'branches': instance.branches};
