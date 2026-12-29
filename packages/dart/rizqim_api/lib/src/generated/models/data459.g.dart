// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data459.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data459 _$Data459FromJson(Map<String, dynamic> json) => Data459(
  source: Source.fromJson(json['source'] as String),
  target: Target.fromJson(json['target'] as Map<String, dynamic>),
  itemId: (json['item_id'] as num).toInt(),
  sourceClosed: json['source_closed'] as bool,
  lostDiscount: json['lost_discount'] as String?,
);

Map<String, dynamic> _$Data459ToJson(Data459 instance) => <String, dynamic>{
  'source': instance.source,
  'target': instance.target,
  'item_id': instance.itemId,
  'source_closed': instance.sourceClosed,
  'lost_discount': instance.lostDiscount,
};
