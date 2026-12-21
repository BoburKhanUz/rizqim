// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'hours3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Hours3 _$Hours3FromJson(Map<String, dynamic> json) => Hours3(
  timezone: json['timezone'] as String,
  basis: json['basis'] as String,
  rows: (json['rows'] as List<dynamic>)
      .map((e) => Rows5.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Hours3ToJson(Hours3 instance) => <String, dynamic>{
  'timezone': instance.timezone,
  'basis': instance.basis,
  'rows': instance.rows,
};
