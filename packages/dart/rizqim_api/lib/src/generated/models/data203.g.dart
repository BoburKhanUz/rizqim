// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data203.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data203 _$Data203FromJson(Map<String, dynamic> json) => Data203(
  items: (json['items'] as List<dynamic>)
      .map((e) => Items10.fromJson(e as Map<String, dynamic>))
      .toList(),
  total: json['total'] as String,
);

Map<String, dynamic> _$Data203ToJson(Data203 instance) => <String, dynamic>{
  'items': instance.items,
  'total': instance.total,
};
