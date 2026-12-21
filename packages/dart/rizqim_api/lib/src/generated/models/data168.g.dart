// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data168.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data168 _$Data168FromJson(Map<String, dynamic> json) => Data168(
  items: (json['items'] as List<dynamic>)
      .map((e) => Items9.fromJson(e as Map<String, dynamic>))
      .toList(),
  total: json['total'] as String,
);

Map<String, dynamic> _$Data168ToJson(Data168 instance) => <String, dynamic>{
  'items': instance.items,
  'total': instance.total,
};
