// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data136.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data136 _$Data136FromJson(Map<String, dynamic> json) => Data136(
  copied: (json['copied'] as List<dynamic>)
      .map((e) => Copied.fromJson(e as Map<String, dynamic>))
      .toList(),
  skipped: (json['skipped'] as List<dynamic>)
      .map((e) => Skipped.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data136ToJson(Data136 instance) => <String, dynamic>{
  'copied': instance.copied,
  'skipped': instance.skipped,
};
