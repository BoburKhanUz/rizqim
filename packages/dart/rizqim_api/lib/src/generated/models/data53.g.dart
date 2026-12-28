// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data53.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data53 _$Data53FromJson(Map<String, dynamic> json) => Data53(
  issues: (json['issues'] as List<dynamic>)
      .map((e) => Issues.fromJson(e as Map<String, dynamic>))
      .toList(),
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data53ToJson(Data53 instance) => <String, dynamic>{
  'issues': instance.issues,
  'next_cursor': instance.nextCursor,
};
