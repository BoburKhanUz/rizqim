// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data363.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data363 _$Data363FromJson(Map<String, dynamic> json) => Data363(
  replayed: json['replayed'] as bool,
  count: Count.fromJson(json['count'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data363ToJson(Data363 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'count': instance.count,
};
