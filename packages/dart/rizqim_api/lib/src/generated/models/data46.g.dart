// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data46.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data46 _$Data46FromJson(Map<String, dynamic> json) => Data46(
  deliveries: (json['deliveries'] as List<dynamic>)
      .map((e) => Deliveries2.fromJson(e as Map<String, dynamic>))
      .toList(),
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data46ToJson(Data46 instance) => <String, dynamic>{
  'deliveries': instance.deliveries,
  'next_cursor': instance.nextCursor,
};
