// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data406.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data406 _$Data406FromJson(Map<String, dynamic> json) => Data406(
  staff: (json['staff'] as List<dynamic>)
      .map((e) => Staff10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data406ToJson(Data406 instance) => <String, dynamic>{
  'staff': instance.staff,
};
