// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'refunded_count.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

RefundedCount _$RefundedCountFromJson(Map<String, dynamic> json) =>
    RefundedCount(
      absolute: (json['absolute'] as num).toInt(),
      percent: (json['percent'] as num?)?.toInt(),
    );

Map<String, dynamic> _$RefundedCountToJson(RefundedCount instance) =>
    <String, dynamic>{
      'absolute': instance.absolute,
      'percent': instance.percent,
    };
