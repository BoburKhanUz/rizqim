// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data169.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data169 _$Data169FromJson(Map<String, dynamic> json) => Data169(
  items: (json['items'] as List<dynamic>)
      .map((e) => Items9.fromJson(e as Map<String, dynamic>))
      .toList(),
  total: json['total'] as String,
);

Map<String, dynamic> _$Data169ToJson(Data169 instance) => <String, dynamic>{
  'items': instance.items,
  'total': instance.total,
};
