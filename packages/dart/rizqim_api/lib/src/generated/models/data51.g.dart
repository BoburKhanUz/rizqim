// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data51.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data51 _$Data51FromJson(Map<String, dynamic> json) => Data51(
  issues: (json['issues'] as List<dynamic>)
      .map((e) => Issues.fromJson(e as Map<String, dynamic>))
      .toList(),
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data51ToJson(Data51 instance) => <String, dynamic>{
  'issues': instance.issues,
  'next_cursor': instance.nextCursor,
};
