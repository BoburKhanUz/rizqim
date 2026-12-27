// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data94.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data94 _$Data94FromJson(Map<String, dynamic> json) => Data94(
  copied: (json['copied'] as List<dynamic>)
      .map((e) => Copied.fromJson(e as Map<String, dynamic>))
      .toList(),
  skipped: (json['skipped'] as List<dynamic>)
      .map((e) => Skipped.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data94ToJson(Data94 instance) => <String, dynamic>{
  'copied': instance.copied,
  'skipped': instance.skipped,
};
