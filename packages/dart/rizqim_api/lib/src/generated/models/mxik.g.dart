// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'mxik.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Mxik _$MxikFromJson(Map<String, dynamic> json) => Mxik(
  status: json['status'] as String,
  detail: json['detail'] as String?,
  checked: (json['checked'] as num).toInt(),
  problems: (json['problems'] as List<dynamic>)
      .map((e) => Problems.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$MxikToJson(Mxik instance) => <String, dynamic>{
  'status': instance.status,
  'detail': instance.detail,
  'checked': instance.checked,
  'problems': instance.problems,
};
