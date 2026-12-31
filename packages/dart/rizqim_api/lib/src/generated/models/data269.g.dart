// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data269.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data269 _$Data269FromJson(Map<String, dynamic> json) => Data269(
  items: (json['items'] as List<dynamic>)
      .map((e) => Items24.fromJson(e as Map<String, dynamic>))
      .toList(),
  total: json['total'] as String,
);

Map<String, dynamic> _$Data269ToJson(Data269 instance) => <String, dynamic>{
  'items': instance.items,
  'total': instance.total,
};
