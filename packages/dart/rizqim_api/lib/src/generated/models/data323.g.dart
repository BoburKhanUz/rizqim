// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data323.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data323 _$Data323FromJson(Map<String, dynamic> json) => Data323(
  branchId: (json['branch_id'] as num).toInt(),
  seesMoney: json['sees_money'] as bool,
  movements: (json['movements'] as List<dynamic>)
      .map((e) => Movements.fromJson(e as Map<String, dynamic>))
      .toList(),
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data323ToJson(Data323 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'sees_money': instance.seesMoney,
  'movements': instance.movements,
  'next_cursor': instance.nextCursor,
};
