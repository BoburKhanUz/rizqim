// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data64.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data64 _$Data64FromJson(Map<String, dynamic> json) => Data64(
  deliveries: (json['deliveries'] as List<dynamic>)
      .map((e) => Deliveries2.fromJson(e as Map<String, dynamic>))
      .toList(),
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data64ToJson(Data64 instance) => <String, dynamic>{
  'deliveries': instance.deliveries,
  'next_cursor': instance.nextCursor,
};
