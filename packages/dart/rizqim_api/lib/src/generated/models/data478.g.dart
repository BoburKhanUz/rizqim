// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data478.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data478 _$Data478FromJson(Map<String, dynamic> json) => Data478(
  source: Source.fromJson(json['source'] as String),
  target: Target.fromJson(json['target'] as Map<String, dynamic>),
  itemId: (json['item_id'] as num).toInt(),
  sourceClosed: json['source_closed'] as bool,
  lostDiscount: json['lost_discount'] as String?,
  lostWaived: (json['lost_waived'] as List<dynamic>)
      .map((e) => LostWaived.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data478ToJson(Data478 instance) => <String, dynamic>{
  'source': instance.source,
  'target': instance.target,
  'item_id': instance.itemId,
  'source_closed': instance.sourceClosed,
  'lost_discount': instance.lostDiscount,
  'lost_waived': instance.lostWaived,
};
