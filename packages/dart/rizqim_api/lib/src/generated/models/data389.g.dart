// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data389.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data389 _$Data389FromJson(Map<String, dynamic> json) => Data389(
  replayed: json['replayed'] as bool,
  writeoff: Writeoff.fromJson(json['writeoff'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data389ToJson(Data389 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'writeoff': instance.writeoff,
};
