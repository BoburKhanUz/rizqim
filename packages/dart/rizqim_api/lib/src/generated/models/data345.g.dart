// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data345.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data345 _$Data345FromJson(Map<String, dynamic> json) => Data345(
  replayed: json['replayed'] as bool,
  count: Count.fromJson(json['count'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data345ToJson(Data345 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'count': instance.count,
};
