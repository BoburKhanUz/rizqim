// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data55.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data55 _$Data55FromJson(Map<String, dynamic> json) => Data55(
  issues: (json['issues'] as List<dynamic>)
      .map((e) => Issues.fromJson(e as Map<String, dynamic>))
      .toList(),
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data55ToJson(Data55 instance) => <String, dynamic>{
  'issues': instance.issues,
  'next_cursor': instance.nextCursor,
};
