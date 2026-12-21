// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'info.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Info _$InfoFromJson(Map<String, dynamic> json) => Info(
  deliveredCount: (json['delivered_count'] as num).toInt(),
  revenue: json['revenue'] as String,
  platformCollected: json['platform_collected'] as String,
  storeCollected: json['store_collected'] as String,
  byMethod: (json['by_method'] as List<dynamic>)
      .map((e) => ByMethod.fromJson(e as Map<String, dynamic>))
      .toList(),
  discounts: json['discounts'] as String,
  deliveryFees: json['delivery_fees'] as String,
  partiallyRefunded: json['partially_refunded'] as String,
);

Map<String, dynamic> _$InfoToJson(Info instance) => <String, dynamic>{
  'delivered_count': instance.deliveredCount,
  'revenue': instance.revenue,
  'platform_collected': instance.platformCollected,
  'store_collected': instance.storeCollected,
  'by_method': instance.byMethod,
  'discounts': instance.discounts,
  'delivery_fees': instance.deliveryFees,
  'partially_refunded': instance.partiallyRefunded,
};
