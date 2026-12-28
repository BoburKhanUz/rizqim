// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data324.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data324 _$Data324FromJson(Map<String, dynamic> json) => Data324(
  branchId: (json['branch_id'] as num).toInt(),
  seesMoney: json['sees_money'] as bool,
  receipts: (json['receipts'] as List<dynamic>)
      .map((e) => Receipts2.fromJson(e as Map<String, dynamic>))
      .toList(),
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data324ToJson(Data324 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'sees_money': instance.seesMoney,
  'receipts': instance.receipts,
  'next_cursor': instance.nextCursor,
};
