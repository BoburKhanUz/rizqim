// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data45.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data45 _$Data45FromJson(Map<String, dynamic> json) => Data45(
  deliveries: (json['deliveries'] as List<dynamic>)
      .map((e) => Deliveries2.fromJson(e as Map<String, dynamic>))
      .toList(),
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data45ToJson(Data45 instance) => <String, dynamic>{
  'deliveries': instance.deliveries,
  'next_cursor': instance.nextCursor,
};
