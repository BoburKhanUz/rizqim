// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data54.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data54 _$Data54FromJson(Map<String, dynamic> json) => Data54(
  issues: (json['issues'] as List<dynamic>)
      .map((e) => Issues.fromJson(e as Map<String, dynamic>))
      .toList(),
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data54ToJson(Data54 instance) => <String, dynamic>{
  'issues': instance.issues,
  'next_cursor': instance.nextCursor,
};
