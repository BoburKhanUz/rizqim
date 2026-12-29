// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data37.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data37 _$Data37FromJson(Map<String, dynamic> json) => Data37(
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries2.fromJson(e as Map<String, dynamic>))
      .toList(),
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data37ToJson(Data37 instance) => <String, dynamic>{
  'entries': instance.entries,
  'next_cursor': instance.nextCursor,
};
