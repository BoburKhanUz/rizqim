// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'delivered_count.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DeliveredCount _$DeliveredCountFromJson(Map<String, dynamic> json) =>
    DeliveredCount(
      absolute: (json['absolute'] as num).toInt(),
      percent: (json['percent'] as num?)?.toInt(),
    );

Map<String, dynamic> _$DeliveredCountToJson(DeliveredCount instance) =>
    <String, dynamic>{
      'absolute': instance.absolute,
      'percent': instance.percent,
    };
