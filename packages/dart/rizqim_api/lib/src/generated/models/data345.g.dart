// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data345.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data345 _$Data345FromJson(Map<String, dynamic> json) => Data345(
  branchId: (json['branch_id'] as num).toInt(),
  seesMoney: json['sees_money'] as bool,
  movements: (json['movements'] as List<dynamic>)
      .map((e) => Movements.fromJson(e as Map<String, dynamic>))
      .toList(),
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data345ToJson(Data345 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'sees_money': instance.seesMoney,
  'movements': instance.movements,
  'next_cursor': instance.nextCursor,
};
