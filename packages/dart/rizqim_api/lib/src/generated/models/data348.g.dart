// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data348.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data348 _$Data348FromJson(Map<String, dynamic> json) => Data348(
  branchId: (json['branch_id'] as num).toInt(),
  seesMoney: json['sees_money'] as bool,
  receipts: (json['receipts'] as List<dynamic>)
      .map((e) => Receipts2.fromJson(e as Map<String, dynamic>))
      .toList(),
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data348ToJson(Data348 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'sees_money': instance.seesMoney,
  'receipts': instance.receipts,
  'next_cursor': instance.nextCursor,
};
