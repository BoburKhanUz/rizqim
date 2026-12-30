// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data379.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data379 _$Data379FromJson(Map<String, dynamic> json) => Data379(
  staff: (json['staff'] as List<dynamic>)
      .map((e) => Staff11.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data379ToJson(Data379 instance) => <String, dynamic>{
  'staff': instance.staff,
};
