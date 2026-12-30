// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_orders_preview_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1OrdersPreviewRequestBody _$V1OrdersPreviewRequestBodyFromJson(
  Map<String, dynamic> json,
) => V1OrdersPreviewRequestBody(
  storeId: (json['store_id'] as num).toInt(),
  items: (json['items'] as List<dynamic>)
      .map((e) => Items10.fromJson(e as Map<String, dynamic>))
      .toList(),
  type: Type4.fromJson(json['type'] as String),
  branchId: (json['branch_id'] as num?)?.toInt(),
  latitude: json['latitude'] as num?,
  longitude: json['longitude'] as num?,
  promoCode: json['promo_code'] as String?,
  pickupAt: json['pickup_at'] == null
      ? null
      : DateTime.parse(json['pickup_at'] as String),
);

Map<String, dynamic> _$V1OrdersPreviewRequestBodyToJson(
  V1OrdersPreviewRequestBody instance,
) => <String, dynamic>{
  'store_id': instance.storeId,
  'items': instance.items,
  'type': instance.type,
  'branch_id': instance.branchId,
  'latitude': instance.latitude,
  'longitude': instance.longitude,
  'promo_code': instance.promoCode,
  'pickup_at': instance.pickupAt?.toIso8601String(),
};
