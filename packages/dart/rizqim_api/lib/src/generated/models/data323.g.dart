// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data323.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data323 _$Data323FromJson(Map<String, dynamic> json) => Data323(
  replayed: json['replayed'] as bool,
  count: Count.fromJson(json['count'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data323ToJson(Data323 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'count': instance.count,
};
