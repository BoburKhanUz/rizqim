// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data425.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data425 _$Data425FromJson(Map<String, dynamic> json) => Data425(
  staff: (json['staff'] as List<dynamic>)
      .map((e) => Staff20.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data425ToJson(Data425 instance) => <String, dynamic>{
  'staff': instance.staff,
};
