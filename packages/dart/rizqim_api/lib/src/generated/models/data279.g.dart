// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data279.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data279 _$Data279FromJson(Map<String, dynamic> json) => Data279(
  replayed: json['replayed'] as bool,
  count: Count.fromJson(json['count'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data279ToJson(Data279 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'count': instance.count,
};
