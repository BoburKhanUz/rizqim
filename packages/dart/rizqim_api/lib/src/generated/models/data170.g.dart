// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data170.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data170 _$Data170FromJson(Map<String, dynamic> json) => Data170(
  items: (json['items'] as List<dynamic>)
      .map((e) => Items9.fromJson(e as Map<String, dynamic>))
      .toList(),
  total: json['total'] as String,
);

Map<String, dynamic> _$Data170ToJson(Data170 instance) => <String, dynamic>{
  'items': instance.items,
  'total': instance.total,
};
