// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data36.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data36 _$Data36FromJson(Map<String, dynamic> json) => Data36(
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries2.fromJson(e as Map<String, dynamic>))
      .toList(),
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data36ToJson(Data36 instance) => <String, dynamic>{
  'entries': instance.entries,
  'next_cursor': instance.nextCursor,
};
