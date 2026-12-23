// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'batch_writeoffs6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

BatchWriteoffs6 _$BatchWriteoffs6FromJson(Map<String, dynamic> json) =>
    BatchWriteoffs6(
      count: (json['count'] as num).toInt(),
      items: (json['items'] as List<dynamic>)
          .map((e) => Items69.fromJson(e as Map<String, dynamic>))
          .toList(),
    );

Map<String, dynamic> _$BatchWriteoffs6ToJson(BatchWriteoffs6 instance) =>
    <String, dynamic>{'count': instance.count, 'items': instance.items};
