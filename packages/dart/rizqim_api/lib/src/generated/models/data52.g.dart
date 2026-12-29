// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data52.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data52 _$Data52FromJson(Map<String, dynamic> json) => Data52(
  issues: (json['issues'] as List<dynamic>)
      .map((e) => Issues.fromJson(e as Map<String, dynamic>))
      .toList(),
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data52ToJson(Data52 instance) => <String, dynamic>{
  'issues': instance.issues,
  'next_cursor': instance.nextCursor,
};
