// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data56.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data56 _$Data56FromJson(Map<String, dynamic> json) => Data56(
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries2.fromJson(e as Map<String, dynamic>))
      .toList(),
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data56ToJson(Data56 instance) => <String, dynamic>{
  'entries': instance.entries,
  'next_cursor': instance.nextCursor,
};
