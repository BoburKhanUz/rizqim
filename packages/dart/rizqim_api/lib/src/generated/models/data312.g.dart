// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data312.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data312 _$Data312FromJson(Map<String, dynamic> json) => Data312(
  replayed: json['replayed'] as bool,
  count: Count.fromJson(json['count'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data312ToJson(Data312 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'count': instance.count,
};
