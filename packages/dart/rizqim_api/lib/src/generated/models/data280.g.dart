// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data280.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data280 _$Data280FromJson(Map<String, dynamic> json) => Data280(
  branchId: (json['branch_id'] as num).toInt(),
  seesMoney: json['sees_money'] as bool,
  writeoffs: (json['writeoffs'] as List<dynamic>)
      .map((e) => Writeoffs2.fromJson(e as Map<String, dynamic>))
      .toList(),
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data280ToJson(Data280 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'sees_money': instance.seesMoney,
  'writeoffs': instance.writeoffs,
  'next_cursor': instance.nextCursor,
};
